<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\IdentityAccess\Actions\AcceptInvitation;
use App\Modules\IdentityAccess\Actions\RegisterFromInvitation;
use App\Modules\IdentityAccess\Models\Invitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Tenancy\Contracts\Organizations;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/**
 * Parcours de la personne invitée : consulter l'invitation, créer son compte ou
 * l'accepter avec un compte existant (règles R15, R16).
 */
final class PublicInvitationController extends Controller
{
    public function show(string $token, TenantContext $context, EstablishmentDirectory $establishments, Organizations $organizations): JsonResponse
    {
        // Recherche par hash du jeton secret : le secret désigne lui-même l'établissement.
        $invitation = $context->withoutScope(
            fn (): ?Invitation => SecretToken::isWellFormed($token)
                ? Invitation::query()->where('token_hash', SecretToken::hash($token))->first()
                : null,
        ) ?? throw new BusinessRuleViolation('invitation_not_found', 'Invitation introuvable.', 404);

        $establishment = $establishments->find($invitation->establishment_id);
        $role = Role::query()->find($invitation->role_id);
        $column = $invitation->email !== null ? 'email' : 'phone';

        return new JsonResponse([
            'data' => [
                'status' => $invitation->status(),
                'establishment_name' => $establishment?->name,
                'organization_name' => $organizations->find($invitation->organization_id)?->name,
                'role_name' => $role?->name,
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'expires_at' => $invitation->expires_at->toIso8601ZuluString(),
                // Permet d'orienter vers « se connecter » ou « créer mon compte ».
                'account_exists' => User::query()->where($column, $invitation->target())->exists(),
            ],
        ]);
    }

    public function register(Request $request, string $token, RegisterFromInvitation $register): JsonResponse
    {
        AuthController::assertSessionAvailable($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)],
        ]);

        $user = $register($token, $data['name'], $data['password']);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return new JsonResponse(['data' => AuthController::present($user)], 201);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $invitation = $accept($user, $token);

        return new JsonResponse(['data' => ['establishment_id' => $invitation->establishment_id]]);
    }
}
