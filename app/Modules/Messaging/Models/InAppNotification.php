<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Notification personnelle d'un membre du personnel (§14.5 ; R124, R125).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string|null $recipient_user_id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
final class InAppNotification extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'notifications';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'read_at' => 'datetime',
        ];
    }
}
