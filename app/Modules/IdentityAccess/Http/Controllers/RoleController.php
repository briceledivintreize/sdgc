<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Actions\DeleteCustomRole;
use App\Modules\IdentityAccess\Actions\SaveCustomRole;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\PermissionScope;
use App\Modules\IdentityAccess\Models\Role;
use App\Support\Collections\Ids;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Rôles utilisables dans l'établissement : système + personnalisés (règle R11). */
final class RoleController extends Controller
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actorId = self::userId($request);
        $establishmentId = $this->context->requireEstablishmentId();
        $this->authorizer->authorize($actorId, Permission::TeamView, $establishmentId);

        $mine = $this->authorizer->permissionsIn($actorId, $establishmentId);
        $roles = Role::query()->assignableIn($establishmentId)->orderByDesc('is_system')->orderBy('name')->get();
        $permissions = Role::permissionMap(Ids::of($roles->pluck('id')));

        return new JsonResponse([
            'data' => $roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'key' => $role->key,
                'name' => $role->name,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'permissions' => $permissions[$role->id] ?? [],
                // R8 : l'utilisateur courant peut-il attribuer ce rôle ?
                'assignable' => array_diff($permissions[$role->id] ?? [], $mine) === [],
            ])->values(),
            'available_permissions' => array_map(
                fn (Permission $p): string => $p->value,
                Permission::forScope(PermissionScope::Establishment),
            ),
        ]);
    }

    public function store(Request $request, SaveCustomRole $save): JsonResponse
    {
        $actorId = self::userId($request);
        $this->authorizer->authorize($actorId, Permission::RolesManage, $this->context->requireEstablishmentId());
        $data = self::validated($request);

        $role = $save(
            $actorId, $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
            null, $data['name'], $data['description'] ?? null, $data['permissions'],
        );

        return new JsonResponse(['data' => ['id' => $role->id, 'key' => $role->key, 'name' => $role->name]], 201);
    }

    public function update(Request $request, string $establishment, string $role, SaveCustomRole $save): JsonResponse
    {
        $actorId = self::userId($request);
        $this->authorizer->authorize($actorId, Permission::RolesManage, $this->context->requireEstablishmentId());
        $data = self::validated($request);

        $saved = $save(
            $actorId, $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
            $this->findRole($role), $data['name'], $data['description'] ?? null, $data['permissions'],
        );

        return new JsonResponse(['data' => ['id' => $saved->id, 'key' => $saved->key, 'name' => $saved->name]]);
    }

    public function destroy(Request $request, string $establishment, string $role, DeleteCustomRole $delete): JsonResponse
    {
        $actorId = self::userId($request);
        $this->authorizer->authorize($actorId, Permission::RolesManage, $this->context->requireEstablishmentId());

        $delete($actorId, $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(), $this->findRole($role));

        return new JsonResponse(null, 204);
    }

    /** Un rôle d'un autre établissement est introuvable (404), jamais seulement interdit. */
    private function findRole(string $roleId): Role
    {
        if (! Str::isUuid($roleId)) {
            throw new NotFoundHttpException;
        }

        return Role::query()->assignableIn($this->context->requireEstablishmentId())->find($roleId)
            ?? throw new NotFoundHttpException;
    }

    /** @return array{name: string, description?: string|null, permissions: list<string>} */
    private static function validated(Request $request): array
    {
        /** @var array{name: string, description?: string|null, permissions: list<string>} */
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_map(
                fn (Permission $p): string => $p->value,
                Permission::forScope(PermissionScope::Establishment),
            ))],
        ]);
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
