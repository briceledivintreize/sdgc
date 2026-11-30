<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Establishments\Data\EstablishmentSettings;
use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Contracts\Permission;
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

        $data = $request->validate([
            'tables' => ['sometimes', 'array:allow_shared_sessions,status_after_close'],
            'tables.allow_shared_sessions' => ['sometimes', 'boolean:strict'],
            'tables.status_after_close' => ['sometimes', Rule::in(EstablishmentSettings::STATUS_AFTER_CLOSE)],
            'pricing' => ['sometimes', 'array:prices_include_tax'],
            'pricing.prices_include_tax' => ['sometimes', 'boolean:strict'],
            'orders' => ['sometimes', 'array:require_customer_name,require_customer_phone,allow_notes,business_day_cutoff'],
            'orders.require_customer_name' => ['sometimes', 'boolean:strict'],
            'orders.require_customer_phone' => ['sometimes', 'boolean:strict'],
            'orders.allow_notes' => ['sometimes', 'boolean:strict'],
            'orders.business_day_cutoff' => ['sometimes', 'string', 'regex:'.EstablishmentSettings::CUTOFF_PATTERN],
        ]);

        foreach (array_keys($data) as $group) {
            $permission = self::GROUP_PERMISSIONS[(string) $group] ?? null;

            if ($permission !== null) {
                $this->authorizer()->authorize($userId, $permission, $establishmentId);
            }
        }

        $updated = DB::transaction(function () use ($establishmentId, $data, $establishments, $audit, $userId): EstablishmentSettings {
            $establishment = Establishment::query()->lockForUpdate()->findOrFail($establishmentId);
            $before = $establishments->settings($establishmentId);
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

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
