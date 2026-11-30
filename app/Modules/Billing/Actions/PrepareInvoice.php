<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceOrder;
use App\Modules\Billing\Services\InvoiceLedger;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Data\BillableOrder;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * « Préparer l'addition » (cahier §4.3 ; R128 à R130, R133). Idempotent : redemander
 * l'addition renvoie l'addition ouverte, complétée des commandes facturables arrivées depuis.
 */
final readonly class PrepareInvoice
{
    public function __construct(
        private OrderBillingSource $orders,
        private InvoiceLedger $ledger,
        private EstablishmentDirectory $establishments,
        private TenantContext $tenant,
        private AuditLogger $audit,
    ) {}

    public function __invoke(string $userId, ?string $tableSessionId, ?string $orderId): Invoice
    {
        $establishmentId = $this->tenant->requireEstablishmentId();
        $mode = $this->establishments->settings($establishmentId)->billingMode;
        $order = null;

        if ($orderId !== null) {
            $order = $this->orders->find([$orderId])[$orderId] ?? throw new NotFoundHttpException;
            $tableSessionId = $order->tableSessionId;
        }

        if ($tableSessionId === null || ! Str::isUuid($tableSessionId)) {
            throw new BusinessRuleViolation('invoice_target_required', 'Indiquez la table ou la commande à facturer.', 422);
        }

        if ($mode === 'per_order' && $order === null) {
            throw new BusinessRuleViolation('invoice_order_required', 'En mode « addition par commande », choisissez la commande à facturer.', 422);
        }

        try {
            return DB::transaction(fn (): Invoice => $mode === 'per_order'
                ? $this->forOrder($userId, $order)
                : $this->forSession($userId, $tableSessionId, $mode));
        } catch (UniqueConstraintViolationException) {
            // Préparation simultanée : l'index unique a tranché ; on renvoie l'addition existante.
            return $mode === 'per_order'
                ? $this->existingForOrder((string) $orderId) ?? throw new NotFoundHttpException
                : Invoice::query()->where('table_session_id', $tableSessionId)->where('status', 'open')->firstOrFail();
        }
    }

    private function forOrder(string $userId, BillableOrder $order): Invoice
    {
        $existing = $this->existingForOrder($order->id);

        if ($existing !== null) {
            return $existing;
        }

        if (! $order->isBillable()) {
            throw self::nothingToBill();
        }

        $invoice = $this->create($userId, $order->tableSessionId, 'per_order', $order->currency);
        $this->ledger->attach($invoice, [$order]);
        $this->ledger->bump($invoice, 'InvoicePrepared', ['orders' => 1]);

        return $invoice;
    }

    private function forSession(string $userId, string $tableSessionId, string $mode): Invoice
    {
        $candidates = $this->orders->billableForSession($tableSessionId);
        $invoice = Invoice::query()->where('table_session_id', $tableSessionId)->where('status', 'open')
            ->whereIn('mode', ['per_table', 'shared'])->lockForUpdate()->first();

        if ($invoice === null) {
            $billed = InvoiceOrder::query()->whereIn('order_id', array_map(fn (BillableOrder $o): string => $o->id, $candidates))
                ->pluck('order_id')->map(fn (mixed $id): string => (string) $id)->all();
            $remaining = array_values(array_filter($candidates, fn (BillableOrder $o): bool => ! in_array($o->id, $billed, true)));

            if ($remaining === []) {
                throw self::nothingToBill();
            }

            $invoice = $this->create($userId, $tableSessionId, $mode, $remaining[0]->currency);
        }

        $attached = $this->ledger->attach($invoice, $candidates);

        if ($attached > 0 || $invoice->wasRecentlyCreated) {
            $this->ledger->bump($invoice, 'InvoicePrepared', ['orders_attached' => $attached]);
        }

        return $invoice;
    }

    private function create(string $userId, string $tableSessionId, string $mode, string $currency): Invoice
    {
        $establishment = $this->establishments->find($this->tenant->requireEstablishmentId());
        $year = (int) CarbonImmutable::now($establishment->timezone ?? 'UTC')->format('Y');

        $invoice = Invoice::query()->create([
            'table_session_id' => $tableSessionId,
            'mode' => $mode,
            'invoice_number' => InvoiceLedger::nextNumber($this->tenant->requireEstablishmentId(), $year),
            'status' => 'open',
            'currency' => $currency,
            'subtotal' => 0,
            'tax_total' => 0,
            'discount_total' => 0,
            'total' => 0,
            'issued_by' => $userId,
            'issued_at' => now(),
            'version' => 0,
        ]);

        $this->audit->record(
            'invoice.prepared', 'invoice', $invoice->id,
            $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
            null, ['invoice_number' => $invoice->invoice_number, 'mode' => $mode], $userId,
        );

        return $invoice;
    }

    private function existingForOrder(string $orderId): ?Invoice
    {
        $invoiceId = InvoiceOrder::query()->where('order_id', $orderId)->value('invoice_id');

        return is_string($invoiceId) ? Invoice::query()->find($invoiceId) : null;
    }

    private static function nothingToBill(): BusinessRuleViolation
    {
        return new BusinessRuleViolation(
            'nothing_to_bill',
            'Aucune commande à facturer : les commandes doivent être acceptées, et ni refusées, ni annulées, ni de test.',
            422,
        );
    }
}
