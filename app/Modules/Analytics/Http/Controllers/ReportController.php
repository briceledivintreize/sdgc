<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\FinancialReport;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Support\Errors\BusinessRuleViolation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rapports financiers et tableau de bord du gérant (cahier §9.5, §11.1 ; R144, R145). */
final class ReportController extends Controller
{
    /** Période maximale d'un rapport, en jours (limite de charge, §18). */
    private const MAX_DAYS = 366;

    public function period(Request $request, FinancialReport $report): JsonResponse
    {
        $this->authorizeFor($request, Permission::ReportsView);
        $today = $report->today();
        /** @var array{from?: string, to?: string} $data */
        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $from = $data['from'] ?? $today;
        $to = $data['to'] ?? $from;

        if ($to < $from) {
            throw new BusinessRuleViolation('report_period_invalid', 'La fin de la période précède son début.', 422);
        }

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > self::MAX_DAYS) {
            throw new BusinessRuleViolation('report_period_too_long', 'La période d’un rapport est limitée à un an.', 422);
        }

        return new JsonResponse(['data' => $report->period($from, $to), 'meta' => ['today' => $today]]);
    }

    public function dashboard(Request $request, FinancialReport $report): JsonResponse
    {
        $this->authorizeFor($request, Permission::ReportsView);
        /** @var array{business_date?: string} $data */
        $data = $request->validate(['business_date' => ['sometimes', 'date_format:Y-m-d']]);
        $today = $report->today();

        return new JsonResponse(['data' => $report->dashboard($data['business_date'] ?? $today), 'meta' => ['today' => $today]]);
    }

    private function authorizeFor(Request $request, Permission $permission): void
    {
        $this->authorizer()->authorize((string) $request->user()?->getAuthIdentifier(), $permission, $this->tenant()->requireEstablishmentId());
    }
}
