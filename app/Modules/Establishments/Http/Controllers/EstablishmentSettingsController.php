<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Establishments\Data\EstablishmentSettings;
use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Paramètres de l'établissement (cahier §19). Chaque groupe de paramètres exige
 * la permission du domaine concerné (tables.* → floor.manage).
 */
final class EstablishmentSettingsController extends Controller
{
    /** @var array<string, Permission> groupe de paramètres => permission requise */
    private const GROUP_PERMISSIONS = [
        'tables' => Permission::FloorManage,
        'pricing' => Permission::TaxesManage,
        'orders' => Permission::EstablishmentUpdate,
        'service' => Permission::EstablishmentUpdate,
        'billing' => Permission::EstablishmentUpdate,
    ];

    public function show(Request $request, EstablishmentDirectory $establishments): JsonResponse
    {
        $establishmentId = $this->tenant()->requireEstablishmentId();
        $this->authorizer()->authorize(self::userId($request), Permission::EstablishmentView, $establishmentId);

        return new JsonResponse(['data' => $establishments->settings($establishmentId)->toArray()]);
    }

    public function update(Request $request, EstablishmentDirectory $establishments, AuditLogger $audit): JsonResponse
    {
        $userId = self::userId($request);
        $establishmentId = $this->tenant()->requireEstablishmentId();
        // docs/17 : sans droit de lecture, rien n'est lu ni journalisé.
        $this->authorizer()->authorize($userId, Permission::EstablishmentView, $establishmentId);

        $data = $request->validate([
            'tables' => ['sometimes', 'array:allow_shared_sessions,status_after_close'],
            'tables.allow_shared_sessions' => ['sometimes', 'boolean:strict'],
            'tables.status_after_close' => ['sometimes', Rule::in(EstablishmentSettings::STATUS_AFTER_CLOSE)],
            'pricing' => ['sometimes', 'array:prices_include_tax'],
            'pricing.prices_include_tax' => ['sometimes', 'boolean:strict'],
            'orders' => ['sometimes', 'array:require_customer_name,require_customer_phone,allow_notes,business_day_cutoff,late_warning_minutes,late_alert_minutes'],
            'orders.require_customer_name' => ['sometimes', 'boolean:strict'],
            'orders.require_customer_phone' => ['sometimes', 'boolean:strict'],
            'orders.allow_notes' => ['sometimes', 'boolean:strict'],
            'orders.business_day_cutoff' => ['sometimes', 'string', 'regex:'.EstablishmentSettings::CUTOFF_PATTERN],
            'orders.late_warning_minutes' => ['sometimes', 'integer', 'between:'.implode(',', EstablishmentSettings::LATE_WARNING_RANGE)],
            'orders.late_alert_minutes' => ['sometimes', 'integer', 'between:'.implode(',', EstablishmentSettings::LATE_ALERT_RANGE)],
            'service' => ['sometimes', 'array:call_waiter_enabled,bill_request_enabled'],
            'service.call_waiter_enabled' => ['sometimes', 'boolean:strict'],
            'service.bill_request_enabled' => ['sometimes', 'boolean:strict'],
            'billing' => ['sometimes', 'array:mode'],
            'billing.mode' => ['sometimes', Rule::in(EstablishmentSettings::BILLING_MODES)],
        ]);

        // Une demande vide ne change rien : elle n'écrit pas de faux « réglages modifiés » au journal.
        if ($data === []) {
            throw new BusinessRuleViolation('settings_empty', 'Aucun réglage à modifier.', 422);
        }

        foreach (array_keys($data) as $group) {
            $permission = self::GROUP_PERMISSIONS[(string) $group] ?? null;

            if ($permission !== null) {
                $this->authorizer()->authorize($userId, $permission, $establishmentId);
            }
        }

        $updated = DB::transaction(function () use ($establishmentId, $data, $establishments, $audit, $userId): EstablishmentSettings {
            $establishment = Establishment::query()->lockForUpdate()->findOrFail($establishmentId);
            $before = $establishments->settings($establishmentId);
            self::assertLateThresholds($before, $data);
            $after = $before->merge($data);

            $establishment->forceFill(['settings' => [...$establishment->settings, ...$after->toArray()]])->save();

            $audit->record(
                'establishment.settings_updated', 'establishment', $establishmentId,
                $establishment->organization_id, $establishmentId, $before->toArray(), $after->toArray(), $userId,
            );

            return $after;
        });

        return new JsonResponse(['data' => $updated->toArray()]);
    }

    /**
     * R104 : le seuil de retard doit dépasser celui d'avertissement. Sans ce contrôle,
     * une combinaison invalide retomberait silencieusement sur les valeurs par défaut.
     *
     * @param  array<mixed>  $data
     */
    private static function assertLateThresholds(EstablishmentSettings $current, array $data): void
    {
        $orders = is_array($data['orders'] ?? null) ? $data['orders'] : [];
        $warning = $orders['late_warning_minutes'] ?? $current->lateWarningMinutes;
        $alert = $orders['late_alert_minutes'] ?? $current->lateAlertMinutes;

        if ((int) $warning >= (int) $alert) {
            throw new BusinessRuleViolation(
                'late_thresholds_invalid',
                'Le seuil de retard doit être supérieur au seuil d’avertissement.',
                422,
            );
        }
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
