<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\QrAccess\Models\TableQrToken;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** « Marquer les QR Codes comme imprimés » (§5.4). Télécharger n'est pas imprimer : action explicite. */
final readonly class MarkQrCodesPrinted
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    /**
     * @param  list<string>  $qrCodeIds
     * @return int nombre de QR marqués
     */
    public function __invoke(string $actorId, array $qrCodeIds): int
    {
        return DB::transaction(function () use ($actorId, $qrCodeIds): int {
            // Scope tenant : les identifiants d'un autre établissement sont ignorés.
            $codes = TableQrToken::query()->whereIn('id', $qrCodeIds)->where('status', 'active')->whereNull('printed_at')->get();

            foreach ($codes as $qr) {
                $qr->forceFill(['printed_at' => now()])->save();

                $this->audit->record(
                    'qr.printed', 'qr_code', $qr->id,
                    $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                    null, ['table_id' => $qr->table_id, 'kind' => $qr->kind->value], $actorId,
                );
            }

            return $codes->count();
        });
    }
}
