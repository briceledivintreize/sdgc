<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Attribution d'un rôle. establishment_id NULL = portée organisation.
 *
 * @property string $id
 * @property string $user_id
 * @property string $role_id
 * @property string $organization_id
 * @property string|null $establishment_id
 * @property string|null $granted_by
 */
final class UserRole extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'role_id', 'organization_id', 'establishment_id', 'granted_by'];
}
