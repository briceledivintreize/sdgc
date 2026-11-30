<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Messaging\Actions\Converse;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Ordering\Contracts\OrderLookup;
use App\Support\Collections\Ids;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Chat : côté client par le jeton de suivi, côté personnel avec messages.handle
 * (cahier §8.3 ; R157 à R163).
 */
final class ConversationController extends Controller
{
    // --- Client -----------------------------------------------------------------

    public function customerShow(string $trackingToken, OrderLookup $orders, Converse $converse, UserDirectory $users): JsonResponse
    {
        $order = $orders->byTrackingToken($trackingToken) ?? throw new NotFoundHttpException;
        $conversation = Conversation::query()->where('order_id', $order->id)->with('messages')->first();

        if ($conversation !== null) {
            $converse->markRead($conversation, 'staff');
            $conversation->load('messages');
        }

        return new JsonResponse(['data' => self::forCustomer($conversation, $users)], 200, ['Cache-Control' => 'no-store']);
    }

    public function customerSend(Request $request, string $trackingToken, OrderLookup $orders, Converse $converse, UserDirectory $users): JsonResponse
    {
        $order = $orders->byTrackingToken($trackingToken) ?? throw new NotFoundHttpException;
        $body = self::body($request);
        $converse->fromCustomer($order, $body);
        $conversation = Conversation::query()->where('order_id', $order->id)->with('messages')->firstOrFail();

        return new JsonResponse(['data' => self::forCustomer($conversation, $users)], 201, ['Cache-Control' => 'no-store']);
    }

    // --- Personnel --------------------------------------------------------------

    public function index(Request $request, OrderLookup $orders, TableDirectory $tables): JsonResponse
    {
        $this->authorizeFor($request, Permission::MessagesHandle);

        $conversations = Conversation::query()->orderByDesc('last_message_at')->limit(100)->get();
        $unread = Message::query()->whereIn('conversation_id', $conversations->pluck('id'))
            ->where('sender_type', 'customer')->whereNull('read_at')
            ->selectRaw('conversation_id, count(*) as n')->groupBy('conversation_id')->pluck('n', 'conversation_id');
        $last = Message::query()->whereIn('conversation_id', $conversations->pluck('id'))
            ->orderByDesc('created_at')->get()->unique('conversation_id')->keyBy('conversation_id');
        $orderData = $orders->find(Ids::of($conversations->pluck('order_id')));
        $tableData = $tables->findMany(Ids::of($conversations->pluck('table_id')));

        $rows = $conversations->map(fn (Conversation $c): array => [
            'id' => $c->id,
            'status' => $c->status,
            'order_id' => $c->order_id,
            'order_number' => $orderData[$c->order_id]->number ?? null,
            'table' => isset($tableData[$c->table_id]) ? ['name' => $tableData[$c->table_id]->displayName, 'area' => $tableData[$c->table_id]->areaName] : null,
            'unread' => (int) ($unread[$c->id] ?? 0),
            'last_message' => ($m = $last->get($c->id)) instanceof Message ? ['body' => $m->body, 'sender_type' => $m->sender_type] : null,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
        ])->values()->all();

        // Ouvertes avec des messages non lus d'abord, puis par dernier message (ordre stable).
        usort($rows, fn (array $a, array $b): int => [$a['status'] !== 'open', $a['unread'] === 0, $b['last_message_at'] ?? '']
            <=> [$b['status'] !== 'open', $b['unread'] === 0, $a['last_message_at'] ?? '']);

        return new JsonResponse(['data' => $rows, 'meta' => ['unread' => (int) $unread->sum()]]);
    }

    public function show(Request $request, string $establishment, string $conversation, Converse $converse, OrderLookup $orders, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::MessagesHandle);
        $model = $this->find($conversation);
        $converse->markRead($model, 'customer');

        return new JsonResponse(['data' => $this->forStaff($model, $orders, $tables, $users)]);
    }

    public function reply(Request $request, string $establishment, string $conversation, Converse $converse, OrderLookup $orders, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::MessagesHandle);
        $converse->fromStaff($this->find($conversation)->id, $userId, self::body($request));

        return new JsonResponse(['data' => $this->forStaff($this->find($conversation), $orders, $tables, $users)], 201);
    }

    public function close(Request $request, string $establishment, string $conversation, Converse $converse, OrderLookup $orders, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        return $this->status($request, $conversation, 'closed', $converse, $orders, $tables, $users);
    }

    public function reopen(Request $request, string $establishment, string $conversation, Converse $converse, OrderLookup $orders, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        return $this->status($request, $conversation, 'open', $converse, $orders, $tables, $users);
    }

    private function status(Request $request, string $conversation, string $status, Converse $converse, OrderLookup $orders, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::MessagesHandle);
        $model = $converse->setStatus($this->find($conversation)->id, $userId, $status);

        return new JsonResponse(['data' => $this->forStaff($model, $orders, $tables, $users)]);
    }

    /** @return array<string, mixed> */
    private function forStaff(Conversation $c, OrderLookup $orders, TableDirectory $tables, UserDirectory $users): array
    {
        $c->load('messages');
        $names = $users->names(Ids::of($c->messages->pluck('sender_id')));
        $order = $orders->find([$c->order_id])[$c->order_id] ?? null;
        $table = $tables->find($c->table_id);

        return [
            'id' => $c->id,
            'status' => $c->status,
            'order_id' => $c->order_id,
            'order_number' => $order?->number,
            'order_status' => $order?->status,
            'table' => $table === null ? null : ['name' => $table->displayName, 'area' => $table->areaName],
            'closed_at' => $c->closed_at?->toIso8601String(),
            'messages' => $c->messages->map(fn (Message $m): array => [
                'id' => $m->id,
                'sender_type' => $m->sender_type,
                'author' => $m->sender_type === 'staff' ? ($names[(string) $m->sender_id] ?? null) : null,
                'body' => $m->body,
                'read_at' => $m->read_at?->toIso8601String(),
                'created_at' => $m->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Vue du client (R158) : prénom du membre du personnel seulement.
     *
     * @return array<string, mixed>
     */
    private static function forCustomer(?Conversation $c, UserDirectory $users): array
    {
        if ($c === null) {
            return ['status' => 'open', 'messages' => []];
        }

        $names = $users->names(Ids::of($c->messages->pluck('sender_id')));

        return [
            'status' => $c->status,
            'messages' => $c->messages->map(fn (Message $m): array => [
                'id' => $m->id,
                'sender_type' => $m->sender_type,
                'author' => $m->sender_type === 'staff' ? Str::of($names[(string) $m->sender_id] ?? '')->explode(' ')->first() : null,
                'body' => $m->body,
                'read_at' => $m->read_at?->toIso8601String(),
                'created_at' => $m->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    private static function body(Request $request): string
    {
        /** @var array{body: string} $data */
        // Les espaces seuls deviennent null (middlewares TrimStrings et ConvertEmptyStringsToNull) : refusés.
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:500']]);

        return trim($data['body']);
    }

    private function find(string $conversationId): Conversation
    {
        return (Str::isUuid($conversationId) ? Conversation::query()->find($conversationId) : null) ?? throw new NotFoundHttpException;
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
