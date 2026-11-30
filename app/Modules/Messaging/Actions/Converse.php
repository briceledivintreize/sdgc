<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Messaging\Contracts\Notifier;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Ordering\Data\OrderRef;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Events\EventJournal;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Realtime\RealtimeEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Chat lié à une commande (cahier §8.3 ; R157 à R163). Un message ne modifie jamais
 * la commande (R162).
 */
final readonly class Converse
{
    /** R160 : messages du client par commande. */
    public const CUSTOMER_LIMIT = 30;

    /** R161 : une commande terminée depuis plus longtemps n'accepte plus de message. */
    private const AFTER_FINISH_HOURS = 24;

    public function __construct(
        private Notifier $notifier,
        private TableDirectory $tables,
        private EventJournal $journal,
    ) {}

    public function fromCustomer(OrderRef $order, string $body): Message
    {
        if ($order->finishedAt !== null && CarbonImmutable::parse($order->finishedAt)->lt(CarbonImmutable::now()->subHours(self::AFTER_FINISH_HOURS))) {
            throw new BusinessRuleViolation('conversation_closed', 'Cette commande est terminée : adressez-vous directement au personnel.', 409);
        }

        return DB::transaction(function () use ($order, $body): Message {
            $conversation = $this->openFor($order);

            if ($conversation->status === 'closed') {
                throw new BusinessRuleViolation('conversation_closed', 'Cette conversation a été clôturée par l’établissement : adressez-vous directement au personnel.', 409);
            }

            if (Message::query()->where('conversation_id', $conversation->id)->where('sender_type', 'customer')->count() >= self::CUSTOMER_LIMIT) {
                throw new BusinessRuleViolation('conversation_limit', 'Nombre maximal de messages atteint pour cette commande : adressez-vous directement au personnel.', 409);
            }

            $message = $this->append($conversation, 'customer', null, $body);
            $table = $this->tables->find($order->tableId);

            Realtime::afterCommit(new RealtimeEvent('CustomerMessageReceived', [Channels::floor($order->establishmentId)], [
                'conversation_id' => $conversation->id,
            ]));
            $this->notifier->notifyHolders(
                $order->organizationId, $order->establishmentId, Permission::MessagesHandle, 'customer_message',
                ['conversation_id' => $conversation->id, 'number' => $order->number, 'table' => $table?->displayName],
            );

            return $message;
        });
    }

    public function fromStaff(string $conversationId, string $userId, string $body): Message
    {
        return DB::transaction(function () use ($conversationId, $userId, $body): Message {
            $conversation = $this->lock($conversationId);
            // Répondre vaut lecture des messages du client.
            $this->markRead($conversation, 'customer');
            $message = $this->append($conversation, 'staff', $userId, $body);
            self::updated($conversation);

            return $message;
        });
    }

    /** R159 : l'une des parties lit les messages de l'autre. */
    public function markRead(Conversation $conversation, string $fromSender): void
    {
        $count = Message::query()->where('conversation_id', $conversation->id)
            ->where('sender_type', $fromSender)->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($count > 0) {
            self::updated($conversation);
        }
    }

    /** R161 : clôture et réouverture par le personnel. */
    public function setStatus(string $conversationId, string $userId, string $status): Conversation
    {
        return DB::transaction(function () use ($conversationId, $userId, $status): Conversation {
            $conversation = $this->lock($conversationId);

            if ($conversation->status !== $status) {
                $conversation->forceFill([
                    'status' => $status,
                    'closed_by' => $status === 'closed' ? $userId : null,
                    'closed_at' => $status === 'closed' ? now() : null,
                ])->save();
                $this->journal->record(
                    $conversation->organization_id, $conversation->establishment_id, 'conversation', $conversation->id,
                    $status === 'closed' ? 'ConversationClosed' : 'ConversationReopened', ['by' => $userId],
                    "conversation:{$conversation->id}:{$status}:".Str::uuid7(),
                );
                self::updated($conversation);
            }

            return $conversation;
        });
    }

    private function openFor(OrderRef $order): Conversation
    {
        $existing = Conversation::query()->where('order_id', $order->id)->lockForUpdate()->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(fn (): Conversation => Conversation::query()->create([
                'order_id' => $order->id,
                'customer_session_id' => $order->customerSessionId,
                'table_id' => $order->tableId,
                'status' => 'open',
            ]));
        } catch (UniqueConstraintViolationException) {
            // Deux premiers messages simultanés : une seule conversation (R157).
            return Conversation::query()->where('order_id', $order->id)->lockForUpdate()->firstOrFail();
        }
    }

    private function append(Conversation $conversation, string $senderType, ?string $senderId, string $body): Message
    {
        $message = Message::query()->create([
            'establishment_id' => $conversation->establishment_id,
            'conversation_id' => $conversation->id,
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'body' => $body,
            'created_at' => now(),
        ]);
        $conversation->last_message_at = now();
        $conversation->save();

        $this->journal->record(
            $conversation->organization_id, $conversation->establishment_id, 'conversation', $conversation->id,
            $senderType === 'customer' ? 'CustomerMessageReceived' : 'StaffMessageSent',
            ['message_id' => $message->id, 'order_id' => $conversation->order_id],
            "message:{$message->id}",
        );

        return $message;
    }

    private function lock(string $conversationId): Conversation
    {
        return (Str::isUuid($conversationId) ? Conversation::query()->lockForUpdate()->find($conversationId) : null)
            ?? throw new NotFoundHttpException;
    }

    /** R163 : sans contenu ; le personnel et le client rechargent la conversation. */
    private static function updated(Conversation $conversation): void
    {
        Realtime::afterCommit(new RealtimeEvent('ConversationUpdated', [
            Channels::floor($conversation->establishment_id),
            Channels::tracking($conversation->order_id),
        ], ['conversation_id' => $conversation->id, 'status' => $conversation->status]));
    }
}
