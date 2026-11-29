<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Listeners;

use App\Modules\FloorManagement\Events\TableSessionClosed;
use App\Modules\QrAccess\Models\CustomerSession;
use App\Support\Tenancy\TenantContext;

/**
 * R30 / scénario 16 : à la clôture d'une session de table, toutes les sessions
 * client actives de la table expirent. Le téléphone du groupe précédent ne peut
 * pas commander pour le groupe suivant. Synchrone, dans la transaction de clôture.
 */
final readonly class EndCustomerSessionsOnTableClose
{
    public function __construct(private TenantContext $context) {}

    public function handle(TableSessionClosed $event): void
    {
        $this->context->withoutScope(fn () => CustomerSession::query()
            ->where('establishment_id', $event->establishmentId)
            ->where('table_id', $event->tableId)
            ->where('status', 'active')
            ->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => 'table_session_closed', 'updated_at' => now()]));
    }
}
