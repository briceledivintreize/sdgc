<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Models;

use App\Modules\IdentityAccess\Contracts\PermissionScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Rôle système (establishment_id NULL) ou personnalisé d'un établissement.
 *
 * @property string $id
 * @property string|null $organization_id
 * @property string|null $establishment_id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property PermissionScope $scope
 * @property bool $is_system
 */
final class Role extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'establishment_id', 'key', 'name', 'description', 'scope', 'is_system'];

    protected function casts(): array
    {
        return [
            'scope' => PermissionScope::class,
            'is_system' => 'boolean',
        ];
    }

    /**
     * Rôles utilisables dans un établissement : rôles système de portée
     * établissement + rôles personnalisés de cet établissement.
     *
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    public function scopeAssignableIn(Builder $query, string $establishmentId): Builder
    {
        return $query
            ->where('scope', PermissionScope::Establishment)
            ->where(fn (Builder $q) => $q->where('is_system', true)->orWhere('establishment_id', $establishmentId));
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        /** @var list<string> */
        return DB::table('role_permissions')->where('role_id', $this->id)->orderBy('permission_key')->pluck('permission_key')->all();
    }

    /**
     * @param  list<string>  $roleIds
     * @return array<string, list<string>> identifiant de rôle => permissions
     */
    public static function permissionMap(array $roleIds): array
    {
        $map = array_fill_keys($roleIds, []);

        foreach (DB::table('role_permissions')->whereIn('role_id', $roleIds)->get() as $row) {
            $map[(string) $row->role_id][] = (string) $row->permission_key;
        }

        return $map;
    }

    /** @param list<string> $permissionKeys */
    public function syncPermissions(array $permissionKeys): void
    {
        DB::table('role_permissions')->where('role_id', $this->id)->delete();
        DB::table('role_permissions')->insert(array_map(
            fn (string $key): array => ['role_id' => $this->id, 'permission_key' => $key],
            array_values(array_unique($permissionKeys)),
        ));
    }
}
