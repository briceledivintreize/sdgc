<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\IdentityAccess\Accounts\Identifier;
use App\Modules\IdentityAccess\Actions\CreateInvitation;
use App\Modules\IdentityAccess\Actions\RevokeInvitation;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Mail\InvitationMail;
use App\Modules\IdentityAccess\Models\Invitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Invitations de l'établissement courant (règles R12 à R17). */
final class InvitationController extends Controller
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizer->authorize(self::userId($request), Permission::TeamView, $this->context->requireEstablishmentId());

        $invitations = Invitation::query()
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at')
            ->get();

        $roles = Role::query()->whereIn('id', $invitations->pluck('role_id'))->get()->keyBy('id');

        return new JsonResponse([
            'data' => $invitations->map(fn (Invitation $i): array => [
                'id' => $i->id,
                'email' => $i->email,
                'phone' => $i->phone,
                'role' => ['id' => $i->role_id, 'name' => $roles[$i->role_id]?->name],
                'expires_at' => $i->expires_at->toIso8601ZuluString(),
                'created_at' => $i->created_at->toIso8601ZuluString(),
            ])->values(),
        ]);
    }

    public function store(Request $request, CreateInvitation $create, EstablishmentDirectory $establishments): JsonResponse
    {
        $actorId = self::userId($request);
        $establishmentId = $this->context->requireEstablishmentId();
        $this->authorizer->authorize($actorId, Permission::TeamInvite, $establishmentId);

        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'role_id' => ['required', 'uuid'],
        ]);

        $target = Identifier::parse($data['identifier'])
            ?? throw ValidationException::withMessages(['identifier' => AuthController::identifierMessage()]);

        ['invitation' => $invitation, 'token' => $token] = $create(
            $actorId, $this->context->requireOrganizationId(), $establishmentId, $target, $data['role_id'],
        );

        $url = rtrim((string) config('app.url'), '/').'/pro/invitations/'.$token;
        $role = Role::query()->findOrFail($invitation->role_id);

        if ($invitation->email !== null) {
            /** @var User $actor */
            $actor = $request->user();

            Mail::to($invitation->email)->queue(new InvitationMail(
                $url,
                (string) $establishments->find($establishmentId)?->name,
                $role->name,
                $actor->name,
                $invitation->expires_at->timezone('UTC')->format('d/m/Y à H:i').' (UTC)',
            ));
        }

        return new JsonResponse([
            'data' => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'role' => ['id' => $role->id, 'name' => $role->name],
                'expires_at' => $invitation->expires_at->toIso8601ZuluString(),
                // Montré une seule fois (R13). Pour un téléphone : à transmettre manuellement (R14).
                'invitation_url' => $url,
                'delivery' => $invitation->email !== null ? 'email' : 'manual',
            ],
        ], 201);
    }

    public function destroy(Request $request, string $establishment, string $invitation, RevokeInvitation $revoke): JsonResponse
    {
        $actorId = self::userId($request);
        $this->authorizer->authorize($actorId, Permission::TeamInvite, $this->context->requireEstablishmentId());

        $revoke($actorId, $invitation);

        return new JsonResponse(null, 204);
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
