<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Accounts\Identifier;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Errors\BusinessRuleViolation;

/** Création d'un compte du personnel (règles R1, R2, R4). */
final class RegisterUser
{
    public function __invoke(string $name, Identifier $identifier, string $password, bool $emailVerified = false): User
    {
        $lookup = $identifier->lookup();

        if (User::query()->where($lookup['column'], $lookup['value'])->exists()) {
            throw new BusinessRuleViolation(
                'account_exists',
                'Un compte existe déjà avec cet identifiant. Connectez-vous.',
                409,
            );
        }

        return User::query()->create([
            'name' => $name,
            'email' => $identifier->email,
            'phone' => $identifier->phone,
            'password' => $password,
            'email_verified_at' => $emailVerified && $identifier->email !== null ? now() : null,
        ]);
    }
}
