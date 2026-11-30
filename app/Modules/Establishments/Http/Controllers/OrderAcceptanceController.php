<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Contracts\CatalogStats;
use App\Modules\Establishments\Http\Resources\EstablishmentResource;
use App\Modules\Establishments\Models\Establishment;
use App\Modules\Establishments\States\OrderAcceptanceStatus;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Ouvrir ou suspendre la prise de commandes (R85). */
final class OrderAcceptanceController extends Controller
{
    public function __invoke(Request $request, CatalogStats $catalog, AuditLogger $audit): EstablishmentResource
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $establishmentId = $this->tenant()->requireEstablishmentId();
        $this->authorizer()->authorize($userId, Permission::OrdersToggleAcceptance, $establishmentId);

        $data = $request->validate(['status' => ['required', Rule::enum(OrderAcceptanceStatus::class)]]);
        $status = OrderAcceptanceStatus::from($data['status']);

        if ($status === OrderAcceptanceStatus::Open && ! $catalog->hasProductOnSale($establishmentId)) {
            throw new BusinessRuleViolation(
                'no_product_on_sale',
                'Publiez au moins un produit avant d’ouvrir les commandes.',
                422,
            );
        }

        $establishment = DB::transaction(function () use ($establishmentId, $status, $audit, $userId): Establishment {
            $establishment = Establishment::query()->lockForUpdate()->findOrFail($establishmentId);
            $before = $establishment->order_acceptance_status;

            if ($before !== $status) {
                $establishment->order_acceptance_status = $status;
                $establishment->save();

                $audit->record(
                    $status === OrderAcceptanceStatus::Open ? 'orders.opened' : 'orders.paused', 'establishment', $establishmentId,
                    $establishment->organization_id, $establishmentId,
                    ['order_acceptance_status' => $before->value], ['order_acceptance_status' => $status->value], $userId,
                );
            }

            return $establishment;
        });

        return (new EstablishmentResource($establishment))->withPermissions($this->authorizer()->permissionsIn($userId, $establishmentId));
    }
}
