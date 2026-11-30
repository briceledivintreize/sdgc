<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\CsvExport;
use App\Modules\Analytics\Services\FinancialReport;
use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Support\Errors\BusinessRuleViolation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Rapports financiers et tableau de bord du gérant (cahier §9.5, §11.1 ; R144, R145). */
final class ReportController extends Controller
{
    /** Période maximale d'un rapport, en jours (limite de charge, §18). */
    private const MAX_DAYS = 366;

    public function period(Request $request, FinancialReport $report): JsonResponse
    {
        $this->authorizeFor($request, Permission::ReportsView);
        [$from, $to] = $this->range($request, $report);

        return new JsonResponse(['data' => $report->period($from, $to), 'meta' => ['today' => $report->today()]]);
    }

    public function performance(Request $request, FinancialReport $report): JsonResponse
    {
        $this->authorizeFor($request, Permission::ReportsView);
        [$from, $to] = $this->range($request, $report);

        return new JsonResponse(['data' => $report->performance($from, $to), 'meta' => ['from' => $from, 'to' => $to]]);
    }

    /** R170, R171 : export CSV protégé et journalisé. */
    public function export(Request $request, string $establishment, string $type, FinancialReport $report, CsvExport $csv, AuditLogger $audit): Response
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, Permission::ReportsExport, $this->tenant()->requireEstablishmentId());

        if (! in_array($type, CsvExport::TYPES, true)) {
            throw new NotFoundHttpException;
        }

        [$from, $to] = $this->range($request, $report);
        $content = $csv->build($type, $from, $to);

        $audit->record(
            'report.exported', 'export', null,
            $this->tenant()->requireOrganizationId(), $this->tenant()->requireEstablishmentId(),
            null, ['type' => $type, 'from' => $from, 'to' => $to], $userId,
        );

        return new Response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$type}-{$from}-{$to}.csv\"",
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{0: string, 1: string} */
    private function range(Request $request, FinancialReport $report): array
    {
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

        return [$from, $to];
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
