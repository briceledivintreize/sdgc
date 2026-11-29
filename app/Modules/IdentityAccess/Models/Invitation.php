<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Invitation à rejoindre un établissement (règles R12 à R17).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string|null $email
 * @property string|null $phone
 * @property string $role_id
 * @property string $token_hash
 * @property string $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property string|null $accepted_by
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 */
final class Invitation extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $fillable = [
        'organization_id', 'establishment_id', 'email', 'phone', 'role_id', 'token_hash',
        'invited_by', 'expires_at', 'accepted_at', 'accepted_by', 'revoked_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

    public function target(): string
    {
        return (string) ($this->email ?? $this->phone);
    }
}
