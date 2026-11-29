<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Actions\SetMemberStatus;
use App\Modules\IdentityAccess\Actions\UpdateMemberRoles;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\MemberStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Membres de l'établissement courant et leurs rôles. */
final class TeamController extends Controller
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request, Memberships $memberships): JsonResponse
    {
        $establishmentId = $this->context->requireEstablishmentId();
        $organizationId = $this->context->requireOrganizationId();
        $this->authorizer->authorize(self::userId($request), Permission::TeamView, $establishmentId);

        $members = collect($memberships->establishmentMembers($establishmentId))->keyBy('userId');

        // Propriétaires de l'organisation : accès à tous les établissements sans adhésion.
        $assignments = UserRole::query()
            ->where('organization_id', $organizationId)
            ->where(fn ($q) => $q->whereNull('establishment_id')->orWhere('establishment_id', $establishmentId))
            ->get();

        $userIds = $members->keys()->merge($assignments->whereNull('establishment_id')->pluck('user_id'))->unique()->values();
        $users = User::query()->whereIn('id', $userIds)->orderBy('name')->get();
        $roles = Role::query()->whereIn('id', $assignments->pluck('role_id')->unique())->get()->keyBy('id');

        return new JsonResponse([
            'data' => $users->map(function (User $user) use ($members, $assignments, $roles): array {
                $userRoles = $assignments->where('user_id', $user->id);
                $isOwner = $userRoles->whereNull('establishment_id')->isNotEmpty();
                $member = $members->get($user->id);

                return [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'status' => $isOwner ? 'active' : $member?->status->value,
                    'is_owner' => $isOwner,
                    'roles' => $userRoles->map(fn (UserRole $a): array => [
                        'id' => $a->role_id,
                        'key' => $roles[$a->role_id]?->key,
                        'name' => $roles[$a->role_id]?->name,
                        'scope' => $a->establishment_id === null ? 'organization' : 'establishment',
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    public function updateRoles(Request $request, string $establishment, string $user, UpdateMemberRoles $update): JsonResponse
    {
        $actorId = self::userId($request);
        $this->authorizer->authorize($actorId, Permission::TeamManage, $this->context->requireEstablishmentId());

        $data = $request->validate([
            'role_ids' => ['required', 'array', 'min:1', 'max:10'],
            'role_ids.*' => ['required', 'uuid', 'distinct'],
        ]);

        $update($actorId, $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(), self::uuid($user), $data['role_ids']);

        return new JsonResponse(null, 204);
    }

    public function updateStatus(Request $request, string $establishment, string $user, SetMemberStatus $setStatus): JsonResponse
    {
        $actorId = self::userId($request);
        $this->authorizer->authorize($actorId, Permission::TeamManage, $this->context->requireEstablishmentId());

        $data = $request->validate(['status' => ['required', Rule::enum(MemberStatus::class)]]);

        $setStatus(
            $actorId,
            $this->context->requireOrganizationId(),
            $this->context->requireEstablishmentId(),
            self::uuid($user),
            MemberStatus::from($data['status']),
        );

        return new JsonResponse(null, 204);
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }

    private static function uuid(string $value): string
    {
        return Str::isUuid($value) ? $value : throw new NotFoundHttpException;
    }
}
