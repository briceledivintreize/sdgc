<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Contracts\CollectionStats;
use App\Modules\CashRegister\Actions\OperateCashSession;
use App\Modules\CashRegister\Models\CashMovement;
use App\Modules\CashRegister\Models\CashSession;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Support\Collections\Ids;
use App\Support\Money\Money;
use App\Support\Money\MoneyInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Caisse : session courante, historique, ouverture, mouvements, clôture (R139 à R142). */
final class CashController extends Controller
{
    public function current(Request $request, CollectionStats $stats, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::BillingView);
        $session = CashSession::query()->where('status', 'open')->with('movements')->first();

        return new JsonResponse(['data' => $session === null ? null : self::report($session, $stats, $users)]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeFor($request, Permission::BillingView);
        $sessions = CashSession::query()->orderByDesc('opened_at')->limit(30)->get();

        return new JsonResponse([
            'data' => $sessions->map(fn (CashSession $s): array => self::summary($s))->values(),
        ]);
    }

    public function show(Request $request, string $establishment, string $cashSession, CollectionStats $stats, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::BillingView);
        $session = (Str::isUuid($cashSession) ? CashSession::query()->with('movements')->find($cashSession) : null)
            ?? throw new NotFoundHttpException;

        return new JsonResponse(['data' => self::report($session, $stats, $users)]);
    }

    public function open(Request $request, OperateCashSession $operate, EstablishmentDirectory $establishments, CollectionStats $stats, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::CashOperate);
        $currency = $this->currency($establishments);
        $data = $request->validate(['opening_amount' => ['required', MoneyInput::rule($currency, allowZero: true)]]);

        $session = $operate->open($userId, MoneyInput::toMinor($data['opening_amount'], $currency), $currency);

        return new JsonResponse(['data' => self::report($session->load('movements'), $stats, $users)], 201);
    }

    public function movement(Request $request, OperateCashSession $operate, EstablishmentDirectory $establishments): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::CashOperate);
        $currency = $this->currency($establishments);
        /** @var array{type: 'deposit'|'expense'|'withdrawal', amount: string, reason: string} $data */
        $data = $request->validate([
            'type' => ['required', Rule::in(CashMovement::MANUAL)],
            'amount' => ['required', MoneyInput::rule($currency)],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $movement = $operate->movement($userId, $data['type'], MoneyInput::toMinor($data['amount'], $currency), $data['reason']);

        return new JsonResponse(['data' => self::movementData($movement, $currency, [])], 201);
    }

    public function close(Request $request, string $establishment, string $cashSession, OperateCashSession $operate, CollectionStats $stats, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::CashOperate);
        $currency = (string) (CashSession::query()->whereKey(Str::isUuid($cashSession) ? $cashSession : null)->value('currency') ?? throw new NotFoundHttpException);
        /** @var array{counted_amount: string, note?: string|null} $data */
        $data = $request->validate([
            'counted_amount' => ['required', MoneyInput::rule($currency, allowZero: true)],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $session = $operate->close($userId, $cashSession, MoneyInput::toMinor($data['counted_amount'], $currency), $data['note'] ?? null);

        return new JsonResponse(['data' => self::report($session->load('movements'), $stats, $users)]);
    }

    /** @return array<string, mixed> */
    private static function summary(CashSession $s): array
    {
        $money = fn (?int $amount): ?array => $amount === null ? null : Money::of($amount, $s->currency)->toApi();

        return [
            'id' => $s->id,
            'status' => $s->status,
            'opened_at' => $s->opened_at->toIso8601String(),
            'closed_at' => $s->closed_at?->toIso8601String(),
            'opening_amount' => $money($s->opening_amount),
            'expected_amount' => $money($s->expected_amount),
            'closing_amount' => $money($s->closing_amount),
            'discrepancy' => $money($s->discrepancy),
            'closing_note' => $s->closing_note,
        ];
    }

    /**
     * R142 : rapport de session.
     *
     * @return array<string, mixed>
     */
    private static function report(CashSession $s, CollectionStats $stats, UserDirectory $users): array
    {
        $collections = $stats->forCashSession($s->id);
        $names = $users->names(Ids::of([$s->opened_by, $s->closed_by, ...$s->movements->pluck('created_by')->all()]));
        $money = fn (int $amount): array => Money::of($amount, $s->currency)->toApi();
        $byType = [];

        foreach ($s->movements as $m) {
            $byType[$m->type] = ($byType[$m->type] ?? 0) + $m->amount;
        }

        return [
            ...self::summary($s),
            'opened_by' => $s->opened_by === null ? null : ($names[$s->opened_by] ?? null),
            'closed_by' => $s->closed_by === null ? null : ($names[$s->closed_by] ?? null),
            'current_expected' => $money($s->status === 'open' ? $s->expected() : (int) $s->expected_amount),
            'totals_by_type' => array_map($money, $byType),
            'payments_by_method' => array_map(
                fn (array $row): array => ['count' => $row['count'], 'amount' => $money($row['amount'])],
                $collections['by_method'],
            ),
            'tips' => $money($collections['tips']),
            'refunds' => $money($collections['refunds']),
            'voided' => $money($collections['voided']),
            'movements' => $s->movements->map(fn (CashMovement $m): array => self::movementData($m, $s->currency, $names))->values()->all(),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private static function movementData(CashMovement $m, string $currency, array $names): array
    {
        return [
            'id' => $m->id,
            'type' => $m->type,
            'direction' => $m->direction,
            'amount' => Money::of($m->amount, $currency)->toApi(),
            'reason' => $m->reason,
            'reference_type' => $m->reference_type,
            'reference_id' => $m->reference_id,
            'created_by' => $m->created_by === null ? null : ($names[$m->created_by] ?? null),
            'created_at' => $m->created_at->toIso8601String(),
        ];
    }

    private function currency(EstablishmentDirectory $establishments): string
    {
        return $establishments->find($this->tenant()->requireEstablishmentId())->currency ?? 'XAF';
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
