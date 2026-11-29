<?php

declare(strict_types=1);

namespace App\Modules\AuditSecurity\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Entrée du journal d'audit, en ajout seul (règle R19) : toute modification ou
 * suppression lève une exception.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $establishment_id
 * @property string|null $actor_user_id
 * @property string $action
 * @property string $entity_type
 * @property string|null $entity_id
 * @property array<string, mixed>|null $before_snapshot
 * @property array<string, mixed>|null $after_snapshot
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
final class AuditLog extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id', 'establishment_id', 'actor_user_id', 'action', 'entity_type', 'entity_id',
        'before_snapshot', 'after_snapshot', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Le journal d’audit est en ajout seul.'));
        self::deleting(fn () => throw new LogicException('Le journal d’audit est en ajout seul.'));
    }
}
