<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Contracts;

use App\Modules\QrAccess\Data\CustomerSessionData;

interface CustomerSessions
{
    /** Nom du cookie httpOnly portant le jeton de session client (R40). */
    public const COOKIE = 'sgdc_customer_session';

    /** Clé d'attribut de requête où le middleware « customer.session » dépose la session. */
    public const REQUEST_ATTRIBUTE = 'customer_session';

    /** Session active et non expirée correspondant au jeton, sinon null (R42). */
    public function resolve(?string $plainToken): ?CustomerSessionData;

    /** R77 : rattache la session client à la session de table (ouverte à la première commande). */
    public function attachTableSession(string $customerSessionId, string $tableSessionId): void;
}
