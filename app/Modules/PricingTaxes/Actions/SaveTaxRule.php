<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\PricingTaxes\Models\TaxRule;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Création ou modification d'une règle de taxe (R58, R60). */
final readonly class SaveTaxRule
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    /** @param array{name?: string, rate_basis_points?: int, is_default?: bool, status?: string} $data */
    public function __invoke(string $actorId, ?TaxRule $rule, array $data): TaxRule
    {
        if (isset($data['name'])) {
            $taken = TaxRule::query()
                ->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])
                ->when($rule !== null, fn ($q) => $q->whereKeyNot($rule?->id))
                ->exists();

            if ($taken) {
                throw new BusinessRuleViolation('tax_rule_name_taken', 'Une règle de taxe porte déjà ce nom.', 422);
            }
        }

        if (($data['status'] ?? null) === 'inactive' && ($data['is_default'] ?? $rule?->is_default)) {
            throw new BusinessRuleViolation('tax_rule_default_inactive', 'La règle par défaut ne peut pas être archivée : choisissez d’abord une autre règle par défaut.', 422);
        }

        return DB::transaction(function () use ($actorId, $rule, $data): TaxRule {
            $before = $rule?->auditSnapshot();

            // Une seule règle par défaut (index unique partiel) : on retire l'ancienne d'abord.
            if (($data['is_default'] ?? false) === true) {
                TaxRule::query()->where('is_default', true)
                    ->when($rule !== null, fn ($q) => $q->whereKeyNot($rule?->id))
                    ->update(['is_default' => false, 'updated_at' => now()]);
            }

            $model = $rule ?? new TaxRule;
            $model->fill($data)->save();

            $this->audit->record(
                $rule === null ? 'tax_rule.created' : 'tax_rule.updated', 'tax_rule', $model->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, $model->auditSnapshot(), $actorId,
            );

            return $model;
        });
    }
}
