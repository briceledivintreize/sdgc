<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\PricingTaxes\Models\TaxRule;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** R60 : une règle utilisée (clé étrangère des produits) ne se supprime pas ; on l'archive. */
final readonly class DeleteTaxRule
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    public function __invoke(string $actorId, TaxRule $rule): void
    {
        if ($rule->is_default) {
            throw new BusinessRuleViolation('tax_rule_is_default', 'Choisissez d’abord une autre règle par défaut.', 409);
        }

        try {
            DB::transaction(function () use ($actorId, $rule): void {
                $before = $rule->auditSnapshot();
                $rule->delete();

                $this->audit->record(
                    'tax_rule.deleted', 'tax_rule', $rule->id,
                    $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                    $before, null, $actorId,
                );
            });
        } catch (QueryException) {
            throw new BusinessRuleViolation('tax_rule_in_use', 'Cette règle est utilisée par des produits : archivez-la plutôt.', 409);
        }
    }
}
