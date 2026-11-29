<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Actions;

use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Establishments\Data\EstablishmentData;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Data\TableData;
use App\Modules\QrAccess\Models\TableQrToken;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;

/**
 * Résolution publique d'un jeton QR (cahier §4.1 ; règles R36, R37).
 * Sans effet de bord (R39) : ne crée ni session client ni session de table.
 */
final readonly class ResolveQrToken
{
    public function __construct(
        private TenantContext $context,
        private TableDirectory $tables,
        private EstablishmentDirectory $establishments,
    ) {}

    /** @return array{qr: TableQrToken, table: TableData, establishment: EstablishmentData} */
    public function __invoke(string $plainToken, bool $forUpdate = false): array
    {
        // Recherche par hash du secret, hors contexte tenant : le jeton désigne
        // lui-même son établissement (TenantContext::withoutScope justifié).
        $qr = $this->context->withoutScope(function () use ($plainToken, $forUpdate): ?TableQrToken {
            if (! SecretToken::isWellFormed($plainToken)) {
                return null;
            }

            $query = TableQrToken::query()->where('public_token_hash', SecretToken::hash($plainToken));

            return ($forUpdate ? $query->lockForUpdate() : $query)->first();
        });

        // R36 : inconnu, révoqué ou mal formé → même réponse.
        if ($qr === null || ! $qr->isActive()) {
            throw self::invalid();
        }

        $table = $this->tables->findTrusted($qr->table_id) ?? throw self::invalid();
        $establishment = $this->establishments->find($qr->establishment_id) ?? throw self::invalid();

        if (! $establishment->isActive()) {
            throw new BusinessRuleViolation('establishment_unavailable', 'Cet établissement n’est pas disponible pour le moment.', 409);
        }

        if ($table->isOutOfService()) {
            throw new BusinessRuleViolation(
                'table_unavailable',
                'Cette table est momentanément indisponible. Adressez-vous au personnel.',
                409,
                ['establishment_name' => $establishment->name, 'table_name' => $table->displayName],
            );
        }

        return ['qr' => $qr, 'table' => $table, 'establishment' => $establishment];
    }

    private static function invalid(): BusinessRuleViolation
    {
        return new BusinessRuleViolation('qr_invalid', 'Ce QR Code n’est pas ou plus valide. Adressez-vous au personnel.', 404);
    }
}
