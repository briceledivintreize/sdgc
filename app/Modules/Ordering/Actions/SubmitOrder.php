<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Catalog\Contracts\CatalogReader;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Establishments\Data\EstablishmentData;
use App\Modules\Establishments\Data\EstablishmentSettings;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\Ordering\Events\OrderBroadcast;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\OrderStatusHistory;
use App\Modules\Ordering\Services\BusinessDay;
use App\Modules\Ordering\Services\OrderLineBuilder;
use App\Modules\Ordering\Services\OrderNumberAllocator;
use App\Modules\Ordering\States\OrderItemStatus;
use App\Modules\Ordering\States\OrderStatus;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Data\CustomerSessionData;
use App\Support\Contact\PhoneNumber;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Events\EventJournal;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Security\SecretToken;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Soumission d'une commande depuis le téléphone du client (cahier §4.4, §7.1, §12.4 ;
 * règles R71 à R82). Tout est revalidé et recalculé côté serveur, en une transaction.
 */
final readonly class SubmitOrder
{
    public function __construct(
        private EstablishmentDirectory $establishments,
        private TableDirectory $tables,
        private TableSessions $tableSessions,
        private CustomerSessions $customerSessions,
        private OrderLineBuilder $lines,
        private OrderNumberAllocator $numbers,
        private CatalogReader $catalog,
        private EventJournal $journal,
    ) {}

    /**
     * @param  array{items: list<array{product_id: string, quantity: int, option_ids: list<string>, note: string|null}>, customer_name: string|null, customer_phone: string|null, customer_note: string|null}  $input
     * @return array{order: Order, replayed: bool}
     */
    public function __invoke(CustomerSessionData $session, string $idempotencyKey, array $input): array
    {
        $fingerprint = self::fingerprint($input);

        // R75 : la même clé renvoie la même commande — avant toute autre vérification,
        // pour qu'un renvoi après coupure réussisse même si le menu a changé depuis.
        $existing = $this->replay($idempotencyKey, $fingerprint);

        if ($existing !== null) {
            return ['order' => $existing, 'replayed' => true];
        }

        ['establishment' => $establishment, 'settings' => $settings, 'now' => $now, 'lines' => $lines] = $this->priced($session, $input['items']);
        $customer = self::customer($input, $settings->requireCustomerName, $settings->requireCustomerPhone);

        try {
            $order = DB::transaction(fn (): Order => $this->persist(
                $session, $idempotencyKey, $fingerprint, $lines, $customer, $establishment->currency,
                $settings->pricesIncludeTax, BusinessDay::dateFor($now, $settings->businessDayCutoff),
            ));
        } catch (UniqueConstraintViolationException $e) {
            // Deux envois simultanés de la même clé : le second retrouve la commande du premier.
            $existing = $this->replay($idempotencyKey, $fingerprint) ?? throw $e;

            return ['order' => $existing, 'replayed' => true];
        }

        return ['order' => $order, 'replayed' => false];
    }

    /**
     * Devis (R73) : mêmes vérifications et même calcul que la soumission, sans rien
     * enregistrer. Permet au panier d'afficher les taxes et le total du serveur (§4.4).
     *
     * @param  list<array{product_id: string, quantity: int, option_ids: list<string>, note: string|null}>  $items
     * @return array{lines: list<array<string, mixed>>, subtotal: int, tax_total: int, total: int, currency: string, prices_include_tax: bool}
     */
    public function quote(CustomerSessionData $session, array $items): array
    {
        ['establishment' => $establishment, 'settings' => $settings, 'lines' => $lines] = $this->priced($session, $items);

        return [
            'lines' => $lines,
            ...self::totals($lines, $settings->pricesIncludeTax),
            'currency' => $establishment->currency,
            'prices_include_tax' => $settings->pricesIncludeTax,
        ];
    }

    /**
     * R71, R72 : établissement ouvert, table en service, lignes valides ; prix du serveur.
     *
     * @param  list<array{product_id: string, quantity: int, option_ids: list<string>, note: string|null}>  $items
     * @return array{establishment: EstablishmentData, settings: EstablishmentSettings, now: CarbonImmutable, lines: list<array<string, mixed>>}
     */
    private function priced(CustomerSessionData $session, array $items): array
    {
        $establishment = $this->establishments->find($session->establishmentId)
            ?? throw new BusinessRuleViolation('customer_session_required', 'Scannez de nouveau le QR Code de votre table.', 401);
        $settings = $this->establishments->settings($session->establishmentId);
        $table = $this->tables->find($session->tableId)
            ?? throw new BusinessRuleViolation('table_unavailable', 'Cette table est momentanément indisponible. Adressez-vous au personnel.', 409);

        if (! $establishment->acceptsOrders()) {
            throw new BusinessRuleViolation('orders_paused', 'La commande en ligne n’est pas ouverte pour le moment. Adressez-vous au personnel.', 409);
        }

        if ($table->isOutOfService()) {
            throw new BusinessRuleViolation('table_unavailable', 'Cette table est momentanément indisponible. Adressez-vous au personnel.', 409);
        }

        $now = CarbonImmutable::now($establishment->timezone);
        ['lines' => $lines, 'violations' => $violations] = $this->lines->build(
            $items, $now, $table->areaId, $settings->allowNotes, $settings->pricesIncludeTax,
        );

        if ($violations !== []) {
            $unavailable = array_filter($violations, fn (array $v): bool => in_array($v['reason'], OrderLineBuilder::AVAILABILITY_REASONS, true));

            throw new BusinessRuleViolation(
                $unavailable !== [] ? 'items_unavailable' : 'order_invalid',
                $unavailable !== []
                    ? 'Certains articles ne sont plus disponibles. Votre panier est conservé : modifiez-le puis confirmez de nouveau.'
                    : 'Certains choix ne sont pas valides. Vérifiez votre panier.',
                422,
                ['items' => $violations],
            );
        }

        return ['establishment' => $establishment, 'settings' => $settings, 'now' => $now, 'lines' => $lines];
    }

    /**
     * R73 : en TTC la taxe est incluse dans la somme des lignes ; en HT elle s'ajoute.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{subtotal: int, tax_total: int, total: int}
     */
    private static function totals(array $lines, bool $pricesIncludeTax): array
    {
        $subtotal = array_sum(array_map(fn (array $l): int => (int) $l['line_total'], $lines));
        $taxTotal = array_sum(array_map(fn (array $l): int => (int) $l['line_tax'], $lines));

        return ['subtotal' => $subtotal, 'tax_total' => $taxTotal, 'total' => $pricesIncludeTax ? $subtotal : $subtotal + $taxTotal];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array{name: string|null, phone: string|null, note: string|null}  $customer
     */
    private function persist(
        CustomerSessionData $session,
        string $idempotencyKey,
        string $fingerprint,
        array $lines,
        array $customer,
        string $currency,
        bool $pricesIncludeTax,
        string $businessDate,
    ): Order {
        // R77 : session de table de la tablée, ouverte automatiquement si besoin.
        $tableSessionId = $this->tableSessions->ensureOpenForOrder($session->tableId, $session->tableSessionId);

        if ($tableSessionId !== $session->tableSessionId) {
            $this->customerSessions->attachTableSession($session->id, $tableSessionId);
        }

        ['subtotal' => $subtotal, 'tax_total' => $taxTotal, 'total' => $total] = self::totals($lines, $pricesIncludeTax);
        $tracking = SecretToken::generate();

        $order = Order::query()->create([
            'table_session_id' => $tableSessionId,
            'table_id' => $session->tableId,
            'customer_session_id' => $session->id,
            'order_number' => $this->numbers->next($session->establishmentId, $businessDate),
            'business_date' => $businessDate,
            'public_tracking_token_hash' => $tracking->hash,
            'tracking_token_encrypted' => Crypt::encryptString($tracking->plain),
            'idempotency_key' => $idempotencyKey,
            'request_fingerprint' => $fingerprint,
            'source' => 'qr',
            'status' => OrderStatus::Submitted,
            'priority' => 0,
            'subtotal' => $subtotal,
            'discount_total' => 0,
            'tax_total' => $taxTotal,
            'fees_total' => 0,
            'version' => 1,
            'total' => $total,
            'currency' => $currency,
            'prices_include_tax' => $pricesIncludeTax,
            'customer_name' => $customer['name'],
            'customer_phone' => $customer['phone'],
            'customer_note' => $customer['note'],
            'catalog_version' => $this->catalog->currentVersion(),
            'is_test' => $session->isTest,
            'submitted_at' => now(),
        ]);

        foreach ($lines as $index => $line) {
            unset($line['currency']);
            OrderItem::query()->create([
                ...$line,
                'establishment_id' => $order->establishment_id,
                'order_id' => $order->id,
                'status' => OrderItemStatus::Pending,
                'sort_order' => $index,
            ]);
        }

        OrderStatusHistory::query()->create([
            'establishment_id' => $order->establishment_id,
            'order_id' => $order->id,
            'kind' => 'status_changed',
            'from_status' => null,
            'to_status' => OrderStatus::Submitted->value,
            'actor_type' => 'customer',
            'created_at' => now(),
        ]);

        $this->journal->record(
            $order->organization_id, $order->establishment_id, 'order', $order->id, 'OrderSubmitted',
            [
                'order_number' => $order->order_number,
                'business_date' => $businessDate,
                'table_id' => $order->table_id,
                'table_session_id' => $tableSessionId,
                'items' => count($lines),
                'total' => $order->total,
                'currency' => $currency,
                'is_test' => $order->is_test,
            ],
            "order:{$order->id}:submitted",
        );

        // R101 : le tableau des commandes est prévenu après validation de la transaction.
        Realtime::afterCommit(new OrderBroadcast('OrderSubmitted', [Channels::orders($order->establishment_id)], [
            'order_id' => $order->id,
            'status' => $order->status->value,
            'version' => $order->version,
        ]));

        return $order;
    }

    private function replay(string $idempotencyKey, string $fingerprint): ?Order
    {
        $existing = Order::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing === null) {
            return null;
        }

        if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
            throw new BusinessRuleViolation(
                'idempotency_conflict',
                'Cette confirmation a déjà servi pour une autre commande. Rechargez la page.',
                409,
            );
        }

        return $existing;
    }

    /**
     * @param  array{customer_name: string|null, customer_phone: string|null, customer_note: string|null}  $input
     * @return array{name: string|null, phone: string|null, note: string|null}
     */
    private static function customer(array $input, bool $requireName, bool $requirePhone): array
    {
        $name = is_string($input['customer_name']) && trim($input['customer_name']) !== '' ? trim($input['customer_name']) : null;
        $phone = is_string($input['customer_phone']) && trim($input['customer_phone']) !== '' ? PhoneNumber::normalize($input['customer_phone']) : null;

        if (is_string($input['customer_phone']) && trim($input['customer_phone']) !== '' && $phone === null) {
            throw new BusinessRuleViolation('customer_phone_invalid', 'Le téléphone doit être au format international (ex. +237 6 99 99 99 99).', 422);
        }

        if ($requireName && $name === null) {
            throw new BusinessRuleViolation('customer_name_required', 'Indiquez votre nom pour commander.', 422);
        }

        if ($requirePhone && $phone === null) {
            throw new BusinessRuleViolation('customer_phone_required', 'Indiquez votre téléphone pour commander.', 422);
        }

        $note = is_string($input['customer_note']) && trim($input['customer_note']) !== '' ? trim($input['customer_note']) : null;

        return ['name' => $name, 'phone' => $phone, 'note' => $note];
    }

    /**
     * Empreinte canonique du contenu (R75) : même clé + même contenu = même commande.
     *
     * @param  array{items: list<array{product_id: string, quantity: int, option_ids: list<string>, note: string|null}>, customer_name: string|null, customer_phone: string|null, customer_note: string|null}  $input
     */
    private static function fingerprint(array $input): string
    {
        $items = array_map(function (array $i): array {
            $options = $i['option_ids'];
            sort($options);

            return [$i['product_id'], $i['quantity'], $options, $i['note']];
        }, $input['items']);

        return hash('sha256', json_encode([$items, $input['customer_name'], $input['customer_phone'], $input['customer_note']], JSON_THROW_ON_ERROR));
    }
}
