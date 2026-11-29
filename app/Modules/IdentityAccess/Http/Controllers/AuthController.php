<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Accounts\Identifier;
use App\Modules\IdentityAccess\Actions\RegisterUser;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Authentification du personnel par session (Sanctum SPA, cookie httpOnly + CSRF).
 * Règles R1 à R4 (docs/05-roles-permissions.md).
 */
final class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function register(Request $request, RegisterUser $register): JsonResponse
    {
        self::assertSessionAvailable($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)],
        ]);

        $identifier = Identifier::parse($data['identifier'])
            ?? throw ValidationException::withMessages(['identifier' => self::identifierMessage()]);

        $user = $register($data['name'], $identifier, $data['password']);

        $this->startSession($request, $user);

        return new JsonResponse(['data' => self::present($user)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        self::assertSessionAvailable($request);

        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = Identifier::parse($data['identifier']);
        $throttleKey = 'login:'.mb_strtolower($identifier?->value() ?? $data['identifier']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw new ThrottleRequestsException(
                'Trop de tentatives de connexion.',
                headers: ['Retry-After' => (string) RateLimiter::availableIn($throttleKey)],
            );
        }

        $user = null;

        if ($identifier !== null) {
            $lookup = $identifier->lookup();
            $user = User::query()->where($lookup['column'], $lookup['value'])->first();
        }

        // Message identique que le compte existe ou non : pas d'énumération des comptes.
        if ($user === null || ! Hash::check($data['password'], $user->password) || ! $user->isActive()) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages(['identifier' => 'Identifiant ou mot de passe incorrect.']);
        }

        RateLimiter::clear($throttleKey);
        $this->startSession($request, $user);

        return new JsonResponse(['data' => self::present($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return new JsonResponse(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse(['data' => self::present($user)]);
    }

    /**
     * La session n'existe que pour les requêtes venant de l'application web
     * (domaine déclaré dans SANCTUM_STATEFUL_DOMAINS). Tout autre client reçoit une
     * erreur explicite plutôt qu'une erreur interne.
     */
    public static function assertSessionAvailable(Request $request): void
    {
        if (! $request->hasSession()) {
            throw new BusinessRuleViolation(
                'session_unavailable',
                'La connexion se fait depuis l’application web de la plateforme (cookies de session).',
                400,
            );
        }
    }

    private function startSession(Request $request, User $user): void
    {
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
    }

    /** @return array<string, mixed> */
    public static function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'locale' => $user->locale,
        ];
    }

    public static function identifierMessage(): string
    {
        return 'Saisissez un e-mail valide ou un téléphone au format international (ex. +237 6 99 99 99 99).';
    }
}
