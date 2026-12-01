<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Privacy;

use App\Support\Privacy\RetentionPolicy;
use App\Support\Privacy\RetentionTask;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * R185 : les messages d'une conversation sans activité depuis 90 jours sont supprimés ;
 * la conversation reste, vide. Seule exception à l'ajout seul des messages (R188) :
 * requête directe, qui ne passe pas par le modèle.
 */
final readonly class PurgeChatMessages implements RetentionTask
{
    public function name(): string
    {
        return 'chat_messages';
    }

    public function run(RetentionPolicy $policy, bool $dryRun): int
    {
        $messages = DB::table('messages')->whereIn(
            'conversation_id',
            fn (Builder $q) => $q->select('id')->from('conversations')->where('last_message_at', '<', $policy->customerDataBefore),
        );

        return $dryRun ? $messages->count() : $messages->delete();
    }
}
