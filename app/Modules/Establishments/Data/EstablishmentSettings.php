<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Data;

/**
 * Paramètres configurables d'un établissement (cahier §19).
 * Stockés dans establishments.settings (JSONB). Toute valeur absente ou invalide
 * retombe sur sa valeur par défaut : « chaque paramètre doit avoir une valeur par
 * défaut raisonnable et une validation métier ».
 *
 * Chaque phase y ajoute ses paramètres (docs/06 §4, docs/07 §4, docs/08 §4…).
 */
final readonly class EstablishmentSettings
{
    public const STATUS_AFTER_CLOSE = ['available', 'cleaning'];

    /** R128 : modes d'addition (§4.3). */
    public const BILLING_MODES = ['per_order', 'per_table', 'shared'];

    public const CUTOFF_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

    /** Bornes du seuil d'avertissement, en minutes. */
    public const LATE_WARNING_RANGE = [1, 240];

    /** Bornes du seuil de retard, en minutes. */
    public const LATE_ALERT_RANGE = [2, 480];

    public function __construct(
        /** R28 : plusieurs sessions ouvertes sur une même table. */
        public bool $allowSharedTableSessions = false,
        /** R29 : statut de la table après clôture de sa session. */
        public string $tableStatusAfterClose = 'available',
        /** R59 / décision D2 : prix affichés taxes comprises (TTC). */
        public bool $pricesIncludeTax = true,
        /** R79 / décision D4 : nom et téléphone du client facultatifs par défaut. */
        public bool $requireCustomerName = false,
        public bool $requireCustomerPhone = false,
        /** R72 : remarques client autorisées (§4.2 : « si l'établissement l'autorise »). */
        public bool $allowNotes = true,
        /** R76 / décision D4 : heure de bascule de la journée d'exploitation. */
        public string $businessDayCutoff = '05:00',
        /** R104 : seuils de retard, en minutes depuis la réception (§7.6, scénario 18). */
        public int $lateWarningMinutes = 10,
        public int $lateAlertMinutes = 20,
        /** R121 : demandes des clients activées (décision D5). */
        public bool $callWaiterEnabled = true,
        public bool $billRequestEnabled = true,
        /** R128 : addition par commande, regroupée par table (défaut) ou partagée. */
        public string $billingMode = 'per_table',
    ) {}

    /** @param array<mixed> $raw */
    public static function fromArray(array $raw): self
    {
        $tables = is_array($raw['tables'] ?? null) ? $raw['tables'] : [];
        $pricing = is_array($raw['pricing'] ?? null) ? $raw['pricing'] : [];
        $orders = is_array($raw['orders'] ?? null) ? $raw['orders'] : [];
        $service = is_array($raw['service'] ?? null) ? $raw['service'] : [];
        $billing = is_array($raw['billing'] ?? null) ? $raw['billing'] : [];
        $mode = $billing['mode'] ?? null;
        $defaults = new self;

        $bool = fn (array $group, string $key, bool $default): bool => is_bool($group[$key] ?? null) ? $group[$key] : $default;
        $statusAfterClose = $tables['status_after_close'] ?? null;
        $cutoff = $orders['business_day_cutoff'] ?? null;
        $warning = $orders['late_warning_minutes'] ?? null;
        $alert = $orders['late_alert_minutes'] ?? null;
        // Seuils valides seulement ensemble : avertissement < retard (R104).
        $lateValid = is_int($warning) && is_int($alert)
            && $warning >= self::LATE_WARNING_RANGE[0] && $warning <= self::LATE_WARNING_RANGE[1]
            && $alert >= self::LATE_ALERT_RANGE[0] && $alert <= self::LATE_ALERT_RANGE[1]
            && $warning < $alert;

        return new self(
            allowSharedTableSessions: $bool($tables, 'allow_shared_sessions', $defaults->allowSharedTableSessions),
            tableStatusAfterClose: in_array($statusAfterClose, self::STATUS_AFTER_CLOSE, true)
                ? $statusAfterClose
                : $defaults->tableStatusAfterClose,
            pricesIncludeTax: $bool($pricing, 'prices_include_tax', $defaults->pricesIncludeTax),
            requireCustomerName: $bool($orders, 'require_customer_name', $defaults->requireCustomerName),
            requireCustomerPhone: $bool($orders, 'require_customer_phone', $defaults->requireCustomerPhone),
            allowNotes: $bool($orders, 'allow_notes', $defaults->allowNotes),
            businessDayCutoff: is_string($cutoff) && preg_match(self::CUTOFF_PATTERN, $cutoff) === 1
                ? $cutoff
                : $defaults->businessDayCutoff,
            lateWarningMinutes: $lateValid ? $warning : $defaults->lateWarningMinutes,
            lateAlertMinutes: $lateValid ? $alert : $defaults->lateAlertMinutes,
            callWaiterEnabled: $bool($service, 'call_waiter_enabled', $defaults->callWaiterEnabled),
            billRequestEnabled: $bool($service, 'bill_request_enabled', $defaults->billRequestEnabled),
            billingMode: in_array($mode, self::BILLING_MODES, true) ? $mode : $defaults->billingMode,
        );
    }

    /**
     * @return array{
     *     tables: array{allow_shared_sessions: bool, status_after_close: string},
     *     pricing: array{prices_include_tax: bool},
     *     orders: array{require_customer_name: bool, require_customer_phone: bool, allow_notes: bool, business_day_cutoff: string, late_warning_minutes: int, late_alert_minutes: int},
     *     service: array{call_waiter_enabled: bool, bill_request_enabled: bool},
     *     billing: array{mode: string}
     * }
     */
    public function toArray(): array
    {
        return [
            'tables' => [
                'allow_shared_sessions' => $this->allowSharedTableSessions,
                'status_after_close' => $this->tableStatusAfterClose,
            ],
            'pricing' => [
                'prices_include_tax' => $this->pricesIncludeTax,
            ],
            'orders' => [
                'require_customer_name' => $this->requireCustomerName,
                'require_customer_phone' => $this->requireCustomerPhone,
                'allow_notes' => $this->allowNotes,
                'business_day_cutoff' => $this->businessDayCutoff,
                'late_warning_minutes' => $this->lateWarningMinutes,
                'late_alert_minutes' => $this->lateAlertMinutes,
            ],
            'service' => [
                'call_waiter_enabled' => $this->callWaiterEnabled,
                'bill_request_enabled' => $this->billRequestEnabled,
            ],
            'billing' => [
                'mode' => $this->billingMode,
            ],
        ];
    }

    /** @param array<mixed> $changes */
    public function merge(array $changes): self
    {
        return self::fromArray(array_replace_recursive($this->toArray(), $changes));
    }
}
