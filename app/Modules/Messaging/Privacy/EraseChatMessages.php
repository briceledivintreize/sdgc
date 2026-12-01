<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Privacy;

use App\Support\Privacy\ErasureScope;
use App\Support\Privacy\ErasureTask;
use Illuminate\Support\Facades\DB;

/** R197 : messages du chat des commandes du périmètre (requête directe, exception à l'ajout seul). */
final readonly class EraseChatMessages implements ErasureTask
{
    public function name(): string
    {
        return 'chat_messages';
    }

    public function erase(ErasureScope $scope): int
    {
        if ($scope->orderIds === []) {
            return 0;
        }

        return DB::table('messages')->whereIn(
            'conversation_id',
            DB::table('conversations')->whereIn('order_id', $scope->orderIds)->select('id'),
        )->delete();
    }
}
