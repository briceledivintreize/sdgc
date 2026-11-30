<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Message d'une conversation (R158), jamais supprimé. Seul read_at évolue (R159).
 * Toujours lu via sa conversation, elle-même filtrée par le contexte tenant.
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $conversation_id
 * @property string $sender_type customer | staff
 * @property string|null $sender_id
 * @property string $body
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
final class Message extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (Message $message): void {
            if (array_keys($message->getDirty()) !== ['read_at']) {
                throw new LogicException('Un message ne se modifie pas (seul son état de lecture évolue).');
            }
        });
        self::deleting(fn () => throw new LogicException('Un message ne se supprime pas.'));
    }
}
