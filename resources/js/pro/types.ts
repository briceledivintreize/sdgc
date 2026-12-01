/** Contrats de l'API /api/v1 utilisés par l'espace professionnel (voir docs/api/openapi.json). */

export interface User {
    id: string;
    name: string;
    email: string | null;
    phone: string | null;
    locale: string;
}

export type EstablishmentType =
    'restaurant' | 'bar' | 'lounge' | 'nightclub' | 'fast_food' | 'hotel' | 'cafe' | 'event' | 'other';

/** Valeurs éditables de la fiche (formulaire de création et de modification). */
export interface EstablishmentForm {
    name: string;
    type: EstablishmentType;
    /** Code ISO 3166-1 alpha-2 ; vide : autre pays (décision D2). */
    country: string;
    timezone: string;
    currency: string;
    locale: string;
    address: string;
    phone: string;
}

export interface EstablishmentSummary {
    id: string;
    name: string;
    slug: string;
    type: EstablishmentType;
    status: string;
    organization: { id: string; name: string | null };
}

export interface Establishment {
    id: string;
    organization_id: string;
    name: string;
    slug: string;
    type: EstablishmentType;
    address: string | null;
    country: string | null;
    timezone: string;
    currency: string;
    locale: string;
    phone: string | null;
    status: string;
    order_acceptance_status: 'open' | 'paused';
    created_at: string;
    my_permissions: string[];
}

export interface MemberRole {
    id: string;
    key: string | null;
    name: string | null;
    scope: 'organization' | 'establishment';
}

export interface Member {
    user_id: string;
    name: string;
    email: string | null;
    phone: string | null;
    status: 'active' | 'disabled' | null;
    is_owner: boolean;
    roles: MemberRole[];
}

export interface Role {
    id: string;
    key: string;
    name: string;
    description: string | null;
    is_system: boolean;
    permissions: string[];
    assignable: boolean;
}

export interface PendingInvitation {
    id: string;
    email: string | null;
    phone: string | null;
    role: { id: string; name: string | null };
    expires_at: string;
    created_at: string;
}

export interface CreatedInvitation extends Omit<PendingInvitation, 'created_at'> {
    invitation_url: string;
    delivery: 'email' | 'manual';
}

export interface PublicInvitation {
    status: 'pending' | 'accepted' | 'revoked' | 'expired';
    establishment_name: string | null;
    organization_name: string | null;
    role_name: string | null;
    email: string | null;
    phone: string | null;
    expires_at: string;
    account_exists: boolean;
}

export type TableStatus = 'available' | 'occupied' | 'reserved' | 'cleaning' | 'out_of_service';
export type TableType = 'table' | 'counter' | 'booth' | 'seat' | 'cabin' | 'private_room';

export interface Area {
    id: string;
    name: string;
    description: string | null;
    sort_order: number;
    status: 'active' | 'inactive';
}

export interface OpenSession {
    id: string;
    opened_at: string;
    guest_count: number | null;
    responsible: { id: string; name: string | null } | null;
}

export interface ServiceTable {
    id: string;
    area_id: string;
    display_name: string;
    table_type: TableType;
    capacity: number;
    status: TableStatus;
    notes: string | null;
    sort_order: number;
    open_sessions: OpenSession[];
}

export interface QrCode {
    id: string;
    table_id: string;
    kind: 'production' | 'test';
    version: number;
    status: 'active' | 'revoked';
    url: string | null;
    generated_at: string;
    printed_at: string | null;
}

export interface EstablishmentSettings {
    tables: { allow_shared_sessions: boolean; status_after_close: 'available' | 'cleaning' };
    pricing: { prices_include_tax: boolean };
    orders: {
        require_customer_name: boolean;
        require_customer_phone: boolean;
        allow_notes: boolean;
        business_day_cutoff: string;
        late_warning_minutes: number;
        late_alert_minutes: number;
    };
    service: { call_waiter_enabled: boolean; bill_request_enabled: boolean };
    billing: { mode: 'per_order' | 'per_table' | 'shared' };
}

export interface AuditEntry {
    id: string;
    action: string;
    entity_type: string;
    entity_id: string | null;
    actor: { id: string; name: string | null } | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    created_at: string;
}

// --- Catalogue (Phase 3, docs/07-catalogue.md) -------------------------------

/** Texte traduisible : {"fr": "…", "en": "…"}. */
export type Translatable = Partial<Record<'fr' | 'en', string>>;

/** Montant : entier en unité mineure + forme décimale exacte. */
export interface MoneyAmount {
    amount: number;
    currency: string;
    decimal: string;
}

export type ProductStatus = 'available' | 'sold_out' | 'hidden';
export type StationType = 'kitchen' | 'bar' | 'pastry' | 'pickup' | 'other';

export interface PreparationStation {
    id: string;
    name: string;
    station_type: StationType;
    is_default: boolean;
    status: 'active' | 'inactive';
    sort_order: number;
}

export interface TaxRule {
    id: string;
    name: string;
    rate: string;
    rate_basis_points: number;
    is_default: boolean;
    status: 'active' | 'inactive';
}

export interface Category {
    id: string;
    parent_id: string | null;
    name: Translatable;
    description: Translatable | null;
    image: { large: string; small: string } | null;
    image_status: string;
    sort_order: number;
    status: 'active' | 'hidden';
}

export interface ProductSummary {
    id: string;
    category_id: string;
    name: Translatable;
    description: Translatable | null;
    price: MoneyAmount;
    availability_status: ProductStatus;
    orderable_now: boolean;
    unavailable_reason: string | null;
    image: { large: string; small: string } | null;
    image_status: 'none' | 'processing' | 'ready' | 'failed';
    sku: string | null;
    preparation_station_id: string | null;
    tax_rule_id: string | null;
    preparation_time_minutes: number | null;
    max_quantity_per_order: number | null;
    allergens: string[];
    tags: string[];
    sort_order: number;
    option_groups_count: number | null;
}

export interface ProductOption {
    id?: string;
    name: Translatable;
    price_delta: MoneyAmount | string;
    availability_status: 'available' | 'sold_out';
}

export interface ProductOptionGroup {
    id?: string;
    name: Translatable;
    selection_type: 'single' | 'multiple';
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: ProductOption[];
}

export interface AvailabilityWindow {
    weekday: number;
    starts_at: string;
    ends_at: string;
}

/** Saisie d'un groupe d'options dans l'éditeur (textes dans la langue de l'établissement). */
export interface EditableOption {
    name: string;
    price_delta: string;
    availability_status: 'available' | 'sold_out';
}

export interface EditableGroup {
    name: string;
    selection_type: 'single' | 'multiple';
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: EditableOption[];
}

export interface ProductDetail extends ProductSummary {
    option_groups: ProductOptionGroup[];
    availability_windows: AvailabilityWindow[];
    area_ids: string[];
}

// --- Commandes (Phase 4, docs/08-commandes.md) -------------------------------

export interface Money {
    amount: number;
    currency: string;
    decimal: string;
}

// --- Opérations temps réel (Phase 5, docs/09-operations-temps-reel.md) ---------

export type OrderPriority = 'normal' | 'urgent';
export type LateLevel = 'warning' | 'alert' | null;
export type TicketStatus = 'pending' | 'in_preparation' | 'ready' | 'cancelled';

export interface OrderTicketSummary {
    id: string;
    station_id: string | null;
    station_name: string;
    status: TicketStatus;
}

export interface StaffOrderSummary {
    id: string;
    number: string;
    business_date: string;
    status: string;
    priority: OrderPriority;
    late: LateLevel;
    version: number;
    table: { id: string; name: string; area: string; area_id: string } | null;
    items_count: number;
    total: Money;
    customer_name: string | null;
    customer_note: string | null;
    has_item_notes: boolean;
    /** Postes concernés (§7.3), dès la réception. */
    stations: string[];
    tickets: OrderTicketSummary[];
    /** Serveur affecté (§7.3, R111). */
    assignment: DeliveryAssignment | null;
    open_issues: number;
    is_test: boolean;
    submitted_at: string;
    accepted_at: string | null;
    ready_at: string | null;
}

/** Réglages utiles aux écrans opérationnels (R104). */
export interface OperationsMeta {
    server_time: string;
    late_warning_minutes: number;
    late_alert_minutes: number;
}

export interface OrderBoard {
    data: { active: StaffOrderSummary[]; recent: StaffOrderSummary[] };
    meta: OperationsMeta & { today: string };
}

export interface StationTicket {
    id: string;
    status: TicketStatus;
    station_id: string | null;
    station_name: string;
    created_at: string;
    started_at: string | null;
    ready_at: string | null;
    cancelled_at: string | null;
    order: {
        id: string;
        number: string;
        status: string;
        priority: OrderPriority;
        late: LateLevel;
        version: number;
        table: { id: string; name: string; area: string; area_id: string } | null;
        customer_note: string | null;
        is_test: boolean;
        submitted_at: string;
    };
    items: {
        id: string;
        name: Translatable;
        quantity: number;
        options: { group: Translatable; name: Translatable }[];
        note: string | null;
        status: string;
    }[];
    issues: OrderIssue[];
}

export interface StationBoard {
    data: {
        station: { id: string; name: string; type: StationType; is_default: boolean; is_active: boolean };
        active: StationTicket[];
        recent: StationTicket[];
    };
    meta: OperationsMeta & { can_operate: boolean };
}

export interface KdsStation {
    id: string;
    name: string;
    type: StationType;
    is_default: boolean;
    is_active: boolean;
    can_view: boolean;
    can_operate: boolean;
    member_ids?: string[];
}

export interface KdsStationsResponse {
    data: KdsStation[];
    meta: {
        all_stations: boolean;
        can_operate: boolean;
        can_manage_members: boolean;
        members: { user_id: string; name: string }[];
    };
}

export interface DeliveryAssignment {
    user_id: string | null;
    name: string | null;
    status: 'assigned' | 'picked_up' | 'delivered' | 'released';
    picked_up_at: string | null;
}

export type IssueKind = 'missing' | 'wrong' | 'other';

export interface OrderIssue {
    id: string;
    kind: IssueKind;
    note: string | null;
    status: 'open' | 'resolved';
    item_id: string | null;
    item_name: Translatable | null;
    reported_by: string | null;
    resolved_by: string | null;
    resolution_note: string | null;
    created_at: string;
    resolved_at: string | null;
}

// --- Salle et livraison (Phase 6, docs/10-salle-livraison.md) ------------------

export interface ServiceLine {
    id: string;
    name: Translatable;
    quantity: number;
    options: { group: Translatable; name: Translatable }[];
    note: string | null;
    status: string;
    station_name: string | null;
    ready_at: string | null;
    delivered_at: string | null;
}

export interface ServiceOrder {
    id: string;
    number: string;
    status: string;
    priority: OrderPriority;
    version: number;
    table: { id: string; name: string; area: string; area_id: string } | null;
    customer_name: string | null;
    customer_note: string | null;
    is_test: boolean;
    submitted_at: string;
    ready_since: string | null;
    delivered_at: string | null;
    ready_items: ServiceLine[];
    other_items: ServiceLine[];
    assignment: DeliveryAssignment | null;
    issues: OrderIssue[];
}

export interface ServiceBoard {
    data: {
        to_serve: ServiceOrder[];
        delivered: {
            id: string;
            number: string;
            table: { name: string; area: string } | null;
            delivered_at: string | null;
            delivered_by: string | null;
        }[];
    };
    meta: {
        server_time: string;
        can_assign: boolean;
        can_serve: boolean;
        waiters: { user_id: string; name: string }[];
    };
}

export type ServiceRequestType = 'call_waiter' | 'bill';

export interface ServiceRequestRow {
    id: string;
    type: ServiceRequestType;
    status: 'open' | 'acknowledged' | 'resolved' | 'cancelled';
    note: string | null;
    created_at: string;
    acknowledged_at: string | null;
    resolved_at: string | null;
    table?: { id: string; name: string; area: string | null } | null;
    acknowledged_by?: string | null;
    resolved_by?: string | null;
}

export interface FloorTable {
    id: string;
    area_id: string;
    display_name: string;
    table_type: string;
    capacity: number;
    status: TableStatus;
    sessions: { id: string; opened_at: string; guest_count: number | null; responsible: string | null }[];
    activity: { active_orders: number; ready_items: number; open_issues: number };
    requests: ServiceRequestRow[];
}

export interface FloorOverview {
    data: { id: string; name: string; tables: FloorTable[] }[];
    meta: { server_time: string };
}

export interface InAppNotification {
    id: string;
    type: 'order_ready' | 'service_request' | 'order_issue' | 'delivery_assigned' | 'customer_message' | 'stock_low';
    payload: Record<string, string | number | null>;
    read_at: string | null;
    created_at: string;
}

export interface StaffOrder extends StaffOrderSummary {
    table_session_id: string;
    items: {
        id: string;
        product_id: string | null;
        name: Translatable;
        quantity: number;
        unit_price: Money;
        options: { group: Translatable; name: Translatable; price_delta: Money }[];
        note: string | null;
        line_total: Money;
        line_tax: Money;
        status: string;
        tax_rate_basis_points: number;
        preparation_station_id: string | null;
        preparation_ticket_id: string | null;
        cancelled_reason: string | null;
    }[];
    subtotal: Money;
    tax_total: Money;
    discount_total: Money;
    fees_total: Money;
    currency: string;
    prices_include_tax: boolean;
    customer_phone: string | null;
    customer_note: string | null;
    catalog_version: number;
    issues: OrderIssue[];
    history: {
        kind:
            | 'status_changed'
            | 'priority_changed'
            | 'late_warning'
            | 'late_alert'
            | 'delivery_assigned'
            | 'picked_up'
            | 'items_delivered'
            | 'issue_reported'
            | 'issue_resolved';
        from_status: string | null;
        to_status: string;
        actor_type: 'customer' | 'staff' | 'system';
        changed_by: string | null;
        actor_name: string | null;
        reason: string | null;
        details: Record<string, unknown> | null;
        created_at: string;
    }[];
}

// --- Finance (Phase 7, docs/11-finance.md) ------------------------------------

export type BillingMode = 'per_order' | 'per_table' | 'shared';
export type PaymentMethod = 'cash' | 'card' | 'mobile_money' | 'other';

export interface InvoiceOrderRow {
    id: string;
    number: string;
    status: string;
    total: Money;
    counts: boolean;
    submitted_at: string;
}

export interface InvoiceSummary {
    id: string;
    invoice_number: string;
    mode: BillingMode;
    status: 'open' | 'paid' | 'void';
    table_session_id: string | null;
    table_id: string | null;
    table: { id: string; name: string; area: string } | null;
    order_numbers: string[];
    due: Money;
    paid: Money;
    balance: Money;
    to_refund: boolean;
    balance_left_reason: string | null;
    issued_at: string;
    closed_at: string | null;
    version: number;
}

export interface InvoicePayment {
    id: string;
    amount: Money;
    tip: Money;
    method: PaymentMethod;
    status: 'confirmed' | 'voided';
    reference: string | null;
    payer_label: string | null;
    received_by: string | null;
    paid_at: string;
    void_reason: string | null;
    voided_by: string | null;
    voided_at: string | null;
    refunded: Money;
}

export interface InvoiceDetail extends InvoiceSummary {
    subtotal: Money;
    tax_total: Money;
    discount_total: Money;
    refunded: Money;
    currency: string;
    orders: InvoiceOrderRow[];
    payments: InvoicePayment[];
    refunds: {
        id: string;
        payment_id: string;
        amount: Money;
        reason: string;
        created_by: string | null;
        created_at: string;
    }[];
}

export interface BillingBoard {
    data: {
        to_bill: {
            table_session_id: string;
            table_id: string;
            table: { id: string; name: string; area: string } | null;
            orders: InvoiceOrderRow[];
            total: Money;
        }[];
        open: InvoiceSummary[];
        recent: InvoiceSummary[];
    };
    meta: { billing_mode: BillingMode; can_record: boolean; can_correct: boolean };
}

export interface CashMovementRow {
    id: string;
    type: 'payment_in' | 'payment_void' | 'refund_out' | 'deposit' | 'expense' | 'withdrawal';
    direction: 'in' | 'out';
    amount: Money;
    reason: string | null;
    reference_type: string | null;
    reference_id: string | null;
    created_by: string | null;
    created_at: string;
}

export interface CashSessionReport {
    id: string;
    status: 'open' | 'closed';
    opened_at: string;
    closed_at: string | null;
    opening_amount: Money;
    expected_amount: Money | null;
    closing_amount: Money | null;
    discrepancy: Money | null;
    closing_note: string | null;
    opened_by: string | null;
    closed_by: string | null;
    current_expected: Money;
    totals_by_type: Partial<Record<CashMovementRow['type'], Money>>;
    payments_by_method: Partial<Record<PaymentMethod, { count: number; amount: Money }>>;
    tips: Money;
    refunds: Money;
    voided: Money;
    movements: CashMovementRow[];
}

export interface CountedMoney {
    count: number;
    amount: Money;
}

export interface PeriodReport {
    period: { from: string; to: string; starts_at: string; ends_at: string };
    orders: {
        created: CountedMoney;
        rejected: CountedMoney;
        cancelled: CountedMoney;
        delivered: CountedMoney;
        closed: CountedMoney;
        billable: number;
    };
    revenue: { gross: Money; taxes: Money; discounts: Money; net: Money; average_basket: Money };
    collections: {
        collected: Money;
        tips: Money;
        by_method: Partial<Record<PaymentMethod, CountedMoney>>;
        refunds: CountedMoney;
        voided: CountedMoney;
    };
    outstanding: Money;
    products: { product_id: string | null; name: Translatable; quantity: number; amount: Money }[];
    categories: { category_id: string | null; name: Translatable | null; quantity: number; amount: Money }[];
    cash_discrepancies: {
        id: string;
        closed_at: string;
        expected: Money;
        counted: Money;
        discrepancy: Money;
        note: string | null;
    }[];
}

export interface Dashboard {
    business_date: string;
    operations: {
        incoming: number;
        preparing: number;
        ready: number;
        delivered_today: number;
        late: number;
        occupied_tables: number;
    };
    sales: Money;
    collected: Money;
    outstanding: Money;
    top_products: PeriodReport['products'];
    top_categories: PeriodReport['categories'];
    stations: { station: string; tickets: number; ready: number; average_seconds: number | null }[];
    waiters: { name: string; deliveries: number }[];
    cash_open: boolean;
    stock_alerts: StockAlert[];
}

// --- Phase 9 : échanges, stocks, performance (docs/13-chat-stocks-analytics.md) ---

export interface StockAlert {
    name: string;
    quantity: string;
    threshold: string;
    unit: StockUnit;
}

export interface ConversationSummary {
    id: string;
    status: 'open' | 'closed';
    order_id: string;
    order_number: string | null;
    table: { name: string; area: string } | null;
    unread: number;
    last_message: { body: string; sender_type: 'customer' | 'staff' } | null;
    last_message_at: string | null;
}

export interface ConversationMessage {
    id: string;
    sender_type: 'customer' | 'staff';
    author: string | null;
    body: string;
    read_at: string | null;
    created_at: string;
}

export interface ConversationDetail {
    id: string;
    status: 'open' | 'closed';
    order_id: string;
    order_number: string | null;
    order_status: string | null;
    table: { name: string; area: string } | null;
    closed_at: string | null;
    messages: ConversationMessage[];
}

export type StockUnit = 'piece' | 'g' | 'kg' | 'ml' | 'l';
export type StockMovementType = 'receipt' | 'usage' | 'loss' | 'adjustment';

export interface StockItem {
    id: string;
    name: string;
    unit: StockUnit;
    /** Décimal exact en chaîne (3 décimales au plus) : jamais de flottant. */
    quantity: string;
    threshold: string | null;
    is_low: boolean;
    product_id: string | null;
    status: 'active' | 'archived';
    updated_at: string;
}

export interface StockMovement {
    id: string;
    type: StockMovementType;
    delta: string;
    quantity_after: string;
    reason: string | null;
    reference: string | null;
    created_by: string | null;
    created_at: string;
}

export interface PerformanceReport {
    orders: number;
    average_acceptance_seconds: number | null;
    average_preparation_seconds: number | null;
    average_service_seconds: number | null;
    cancellation_rate_per_mille: number | null;
    complaint_rate_per_mille: number | null;
    late: { count: number; rate_per_mille: number | null };
    orders_per_session_hundredths: number | null;
    duplicates: null;
    by_day: { date: string; orders: number; gross: Money }[];
    by_hour: { hour: number; orders: number }[];
}
