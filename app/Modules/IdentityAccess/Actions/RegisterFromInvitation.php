<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Accounts\Identifier;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Crée le compte d'une personne invitée avec l'identifiant de l'invitation, puis
 * accepte l'invitation, en une seule transaction (règle R15).
 */
final readonly class RegisterFromInvitation
{
    public function __construct(
        private AcceptInvitation $accept,
        private RegisterUser $register,
    ) {}

    public function __invoke(string $plainToken, string $name, string $password): User
    {
        return DB::transaction(function () use ($plainToken, $name, $password): User {
            // Vérifie d'abord l'invitation : aucun compte n'est créé pour une invitation morte.
            $invitation = $this->accept->findPendingForUpdate($plainToken);
            $identifier = Identifier::fromParts($invitation->email, $invitation->phone)
                ?? throw new LogicException('Invitation sans cible valide.');

            // L'e-mail est réputé vérifié : le lien a été reçu à cette adresse.
            $user = ($this->register)($name, $identifier, $password, emailVerified: true);

            ($this->accept)($user, $plainToken);

            return $user;
        });
    }
}
