<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Roles;

use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Aligne la base sur le catalogue en code (enum Permission + SystemRole).
 * Idempotent : peut être relancé à chaque déploiement et à chaque nouvelle phase.
 * Ne touche jamais aux rôles personnalisés, sauf pour retirer une permission
 * qui n'existe plus.
 */
final class PermissionSynchronizer
{
    public function sync(): void
    {
        DB::transaction(function (): void {
            $now = now();

            foreach (Permission::cases() as $permission) {
                DB::table('permissions')->updateOrInsert(
                    ['key' => $permission->value],
                    ['scope' => $permission->scope()->value, 'updated_at' => $now, 'created_at' => $now],
                );
            }

            DB::table('permissions')->whereNotIn('key', Permission::keys())->delete();

            foreach (SystemRole::cases() as $systemRole) {
                $role = Role::query()->whereNull('establishment_id')->where('key', $systemRole->value)->first()
                    ?? new Role(['key' => $systemRole->value, 'is_system' => true]);

                $role->fill([
                    'name' => $systemRole->label(),
                    'description' => $systemRole->description(),
                    'scope' => $systemRole->scope(),
                    'is_system' => true,
                ])->save();

                $role->syncPermissions(array_map(fn (Permission $p): string => $p->value, $systemRole->permissions()));
            }
        });
    }
}
