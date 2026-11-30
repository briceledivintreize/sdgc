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
    };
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

export interface StaffOrderSummary {
    id: string;
    number: string;
    business_date: string;
    status: string;
    table: { id: string; name: string; area: string } | null;
    items_count: number;
    total: Money;
    customer_name: string | null;
    is_test: boolean;
    submitted_at: string;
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
    history: {
        from_status: string | null;
        to_status: string;
        actor_type: 'customer' | 'staff' | 'system';
        changed_by: string | null;
        reason: string | null;
        created_at: string;
    }[];
}
