<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Session anonyme d'un navigateur après un scan (cahier §4.5, §14.5 ; règles R40 à R43).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $table_id
 * @property string $qr_token_id
 * @property string|null $table_session_id
 * @property string $public_session_token_hash
 * @property bool $is_test
 * @property string $status
 * @property Carbon $expires_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $ended_at
 * @property string|null $end_reason
 */
final class CustomerSession extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $fillable = [
        'table_id', 'qr_token_id', 'table_session_id', 'public_session_token_hash', 'is_test',
        'status', 'expires_at', 'last_seen_at', 'ended_at', 'end_reason',
    ];

    protected $hidden = ['public_session_token_hash'];

    protected function casts(): array
    {
        return [
            'is_test' => 'boolean',
            'expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function isUsable(): bool
    {
        return $this->status === 'active' && $this->expires_at->isFuture();
    }
}
