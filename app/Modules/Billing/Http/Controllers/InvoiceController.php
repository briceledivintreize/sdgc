<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\CorrectPayment;
use App\Modules\Billing\Actions\ManageInvoice;
use App\Modules\Billing\Actions\PrepareInvoice;
use App\Modules\Billing\Actions\RecordPayment;
use App\Modules\Billing\Contracts\CollectionStats;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Services\InvoiceLedger;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Data\BillableOrder;
use App\Support\Collections\Ids;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Money\Money;
use App\Support\Money\MoneyInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Additions et paiements côté caisse (cahier §9 ; R128 à R138). Chaque réponse renvoie
 * l'addition à jour, montants recalculés par le serveur.
 */
final class InvoiceController extends Controller
{
    /** Écran de caisse : tables ouvertes à facturer, additions ouvertes, dernières réglées. */
    public function index(
        Request $request,
        TableDirectory $tables,
        OrderBillingSource $orders,
        CollectionStats $stats,
        InvoiceLedger $ledger,
        EstablishmentDirectory $establishments,
    ): JsonResponse {
        $this->authorizeFor($request, Permission::BillingView);
        $establishmentId = $this->tenant()->requireEstablishmentId();

        $open = Invoice::query()->where('status', 'open')->with(['links', 'payments', 'refunds'])->orderBy('issued_at')->get();
        $recent = Invoice::query()->whereIn('status', ['paid', 'void'])->with(['links', 'payments', 'refunds'])
            ->orderByDesc('closed_at')->limit(20)->get();

        $toBill = [];
        $tableIds = [];

        // Résolu ici : TableDirectory et TableSessions ont la même implémentation, et
        // l'injection de méthode n'en fournirait qu'une.
        foreach (app(TableSessions::class)->openSessions() as $session) {
            $billable = $orders->billableForSession($session['id']);
            $billed = $stats->invoicedOrderIds(array_map(fn (BillableOrder $o): string => $o->id, $billable));
            $unbilled = array_values(array_filter($billable, fn (BillableOrder $o): bool => ! in_array($o->id, $billed, true)));

            if ($unbilled !== []) {
                $tableIds[] = $session['table_id'];
                $toBill[] = [
                    'table_session_id' => $session['id'],
                    'table_id' => $session['table_id'],
                    'orders' => array_map(fn (BillableOrder $o): array => self::orderRow($o), $unbilled),
                    'total' => Money::of(array_sum(array_map(fn (BillableOrder $o): int => $o->total, $unbilled)), $unbilled[0]->currency)->toApi(),
                ];
            }
        }

        $invoiceRows = fn ($list): array => array_values($list->map(fn (Invoice $i): array => self::summary($i, $ledger))->all());
        $openRows = $invoiceRows($open);
        $recentRows = $invoiceRows($recent);
        $tableData = $tables->findMany(Ids::of([...$tableIds, ...array_column(array_merge($openRows, $recentRows), 'table_id')]));
        $label = fn (?string $id): ?array => $id !== null && isset($tableData[$id])
            ? ['id' => $id, 'name' => $tableData[$id]->displayName, 'area' => $tableData[$id]->areaName]
            : null;

        return new JsonResponse([
            'data' => [
                'to_bill' => array_map(fn (array $r): array => [...$r, 'table' => $label($r['table_id'])], $toBill),
                'open' => array_map(fn (array $r): array => [...$r, 'table' => $label($r['table_id'])], $openRows),
                'recent' => array_map(fn (array $r): array => [...$r, 'table' => $label($r['table_id'])], $recentRows),
            ],
            'meta' => [
                'billing_mode' => $establishments->settings($establishmentId)->billingMode,
                'can_record' => $this->authorizer()->can(self::userId($request), Permission::PaymentsRecord, $establishmentId),
                'can_correct' => $this->authorizer()->can(self::userId($request), Permission::PaymentsCorrect, $establishmentId),
            ],
        ]);
    }

    public function show(Request $request, string $establishment, string $invoice, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): JsonResponse
    {
        $this->authorizeFor($request, Permission::BillingView);

        return new JsonResponse(['data' => self::detail($this->find($invoice), $ledger, $users, $tables)]);
    }

    public function prepare(Request $request, PrepareInvoice $prepare, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::PaymentsRecord);
        /** @var array{table_session_id?: string, order_id?: string} $data */
        $data = $request->validate([
            'table_session_id' => ['sometimes', 'uuid'],
            'order_id' => ['sometimes', 'uuid'],
        ]);

        $invoice = $prepare($userId, $data['table_session_id'] ?? null, $data['order_id'] ?? null);

        return new JsonResponse(['data' => self::detail($invoice->fresh() ?? $invoice, $ledger, $users, $tables)], $invoice->wasRecentlyCreated ? 201 : 200);
    }

    public function settle(Request $request, string $establishment, string $invoice, ManageInvoice $manage, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::PaymentsRecord);

        return new JsonResponse(['data' => self::detail($manage->settle($invoice, $userId), $ledger, $users, $tables)]);
    }

    public function void(Request $request, string $establishment, string $invoice, ManageInvoice $manage, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::PaymentsCorrect);

        return new JsonResponse(['data' => self::detail($manage->void($invoice, $userId), $ledger, $users, $tables)]);
    }

    /** R134 à R137 : en-tête Idempotency-Key (UUID) obligatoire. */
    public function pay(Request $request, string $establishment, string $invoice, RecordPayment $record, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::PaymentsRecord);
        $key = (string) $request->header('Idempotency-Key', '');

        if (! Str::isUuid($key)) {
            throw new BusinessRuleViolation('idempotency_key_required', 'Le paiement n’a pas pu être identifié. Rouvrez le formulaire puis réessayez.', 400);
        }

        $model = $this->find($invoice);
        $currency = $model->currency;
        /** @var array{amount: string, tip?: string|null, method: string, reference?: string|null, payer_label?: string|null} $data */
        $data = $request->validate([
            'amount' => ['required', MoneyInput::rule($currency)],
            'tip' => ['sometimes', 'nullable', MoneyInput::rule($currency, allowZero: true)],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'reference' => [Rule::requiredIf(in_array($request->input('method'), Payment::REFERENCE_REQUIRED, true)), 'nullable', 'string', 'max:80'],
            'payer_label' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);

        $result = $record($model->id, $userId, $key, [
            'amount' => MoneyInput::toMinor($data['amount'], $currency),
            'tip' => isset($data['tip']) ? MoneyInput::toMinor($data['tip'], $currency) : 0,
            'method' => $data['method'],
            'reference' => self::blank($data['reference'] ?? null),
            'payer_label' => self::blank($data['payer_label'] ?? null),
        ]);

        return new JsonResponse([
            'data' => self::detail($this->find($invoice), $ledger, $users, $tables),
            'meta' => ['payment_id' => $result['payment']->id, 'replayed' => $result['replayed']],
        ], $result['replayed'] ? 200 : 201);
    }

    public function voidPayment(Request $request, string $establishment, string $payment, CorrectPayment $correct, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::PaymentsCorrect);
        $reason = self::reason($request);
        $voided = $correct->void($payment, $userId, $reason);

        return new JsonResponse(['data' => self::detail($this->find($voided->invoice_id), $ledger, $users, $tables)]);
    }

    public function refund(Request $request, string $establishment, string $payment, CorrectPayment $correct, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::PaymentsCorrect);
        $currency = (string) (Payment::query()->whereKey(Str::isUuid($payment) ? $payment : null)->value('currency') ?? throw new NotFoundHttpException);
        $data = $request->validate(['amount' => ['required', MoneyInput::rule($currency)]]);
        $refund = $correct->refund($payment, $userId, MoneyInput::toMinor($data['amount'], $currency), self::reason($request));

        return new JsonResponse(['data' => self::detail($this->find($refund->invoice_id), $ledger, $users, $tables)], 201);
    }

    /** @return array<string, mixed> */
    private static function summary(Invoice $invoice, InvoiceLedger $ledger): array
    {
        $a = $ledger->amounts($invoice);
        $money = fn (int $amount): array => Money::of($amount, $invoice->currency)->toApi();
        $tableId = $a['orders'][0]->tableId ?? null;

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'mode' => $invoice->mode,
            'status' => $invoice->status,
            'table_session_id' => $invoice->table_session_id,
            'table_id' => $tableId,
            'order_numbers' => array_map(fn (BillableOrder $o): string => $o->number, $a['orders']),
            'due' => $money($a['due']),
            'paid' => $money($a['paid'] - $a['refunded']),
            'balance' => $money($a['balance']),
            // R132 : solde négatif après annulation d'une commande payée.
            'to_refund' => $invoice->status === 'open' && $a['balance'] < 0,
            'balance_left_reason' => $invoice->balance_left_reason,
            'issued_at' => $invoice->issued_at->toIso8601String(),
            'closed_at' => $invoice->closed_at?->toIso8601String(),
            'version' => $invoice->version,
        ];
    }

    /** @return array<string, mixed> */
    private static function detail(Invoice $invoice, InvoiceLedger $ledger, UserDirectory $users, TableDirectory $tables): array
    {
        $invoice->unsetRelation('links');
        $invoice->unsetRelation('payments');
        $invoice->unsetRelation('refunds');
        $invoice->load(['links', 'payments', 'refunds']);
        $a = $ledger->amounts($invoice);
        $money = fn (int $amount): array => Money::of($amount, $invoice->currency)->toApi();
        $names = $users->names(Ids::of([
            ...$invoice->payments->pluck('received_by')->all(),
            ...$invoice->payments->pluck('voided_by')->all(),
            ...$invoice->refunds->pluck('created_by')->all(),
        ]));
        $summary = self::summary($invoice, $ledger);
        $table = $summary['table_id'] === null ? null : $tables->find((string) $summary['table_id']);

        return [
            ...$summary,
            'table' => $table === null ? null : ['id' => $table->id, 'name' => $table->displayName, 'area' => $table->areaName],
            'subtotal' => $money($a['subtotal']),
            'tax_total' => $money($a['tax_total']),
            'discount_total' => $money($a['discount_total']),
            'refunded' => $money($a['refunded']),
            'currency' => $invoice->currency,
            'orders' => array_map(fn (BillableOrder $o): array => self::orderRow($o), $a['orders']),
            'payments' => $invoice->payments->map(fn (Payment $p): array => [
                'id' => $p->id,
                'amount' => $money($p->amount),
                'tip' => $money($p->tip_amount),
                'method' => $p->method,
                'status' => $p->status,
                'reference' => $p->reference,
                'payer_label' => $p->payer_label,
                'received_by' => $p->received_by === null ? null : ($names[$p->received_by] ?? null),
                'paid_at' => $p->paid_at->toIso8601String(),
                'void_reason' => $p->void_reason,
                'voided_by' => $p->voided_by === null ? null : ($names[$p->voided_by] ?? null),
                'voided_at' => $p->voided_at?->toIso8601String(),
                'refunded' => $money((int) $invoice->refunds->where('payment_id', $p->id)->sum('amount')),
            ])->values()->all(),
            'refunds' => $invoice->refunds->map(fn (Refund $r): array => [
                'id' => $r->id,
                'payment_id' => $r->payment_id,
                'amount' => $money($r->amount),
                'reason' => $r->reason,
                'created_by' => $r->created_by === null ? null : ($names[$r->created_by] ?? null),
                'created_at' => $r->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function orderRow(BillableOrder $o): array
    {
        return [
            'id' => $o->id,
            'number' => $o->number,
            'status' => $o->status,
            'total' => Money::of($o->total, $o->currency)->toApi(),
            'counts' => $o->countsInDue(),
            'submitted_at' => $o->submittedAt,
        ];
    }

    private function find(string $invoiceId): Invoice
    {
        return (Str::isUuid($invoiceId) ? Invoice::query()->find($invoiceId) : null) ?? throw new NotFoundHttpException;
    }

    /** Motif obligatoire d'une correction (R138) : 3 à 255 caractères. */
    private static function reason(Request $request): string
    {
        /** @var array{reason: string} $data */
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return $data['reason'];
    }

    private static function blank(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = self::userId($request);
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
