import type { ApiMoney } from '@shared/money';

export type Translations = Partial<Record<string, string>>;

export interface MenuOption {
    id: string;
    name: Translations;
    price_delta: ApiMoney;
    available: boolean;
}

export interface MenuOptionGroup {
    id: string;
    name: Translations;
    selection_type: 'single' | 'multiple';
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: MenuOption[];
}

export interface MenuProduct {
    id: string;
    category_id: string;
    name: Translations;
    description: Translations | null;
    image: { large: string; thumb: string } | null;
    price: ApiMoney;
    availability_status: 'available' | 'sold_out';
    max_quantity: number;
    allergens: string[] | null;
    tags: string[] | null;
    option_groups: MenuOptionGroup[];
    available: boolean;
    unavailable_reason: string | null;
}

export interface MenuCategory {
    id: string;
    parent_id: string | null;
    name: Translations;
    description: Translations | null;
    image: { large: string; thumb: string } | null;
}

export interface Menu {
    establishment: { name: string; currency: string; locale: string };
    table: { name: string; label: string; area: string };
    mode: 'production' | 'test';
    ordering: {
        available: boolean;
        reason: string | null;
        allow_notes: boolean;
        require_customer_name: boolean;
        require_customer_phone: boolean;
    };
    prices_include_tax: boolean;
    catalog_version: number;
    categories: MenuCategory[];
    products: MenuProduct[];
}

export interface CustomerOrderItem {
    name: Translations;
    quantity: number;
    unit_price: ApiMoney;
    options: { group: Translations; name: Translations; price_delta: ApiMoney }[];
    note: string | null;
    line_total: ApiMoney;
    line_tax: ApiMoney;
    status: string;
}

export interface CustomerOrder {
    number: string;
    status: string;
    table: string | null;
    items: CustomerOrderItem[];
    subtotal: ApiMoney;
    tax_total: ApiMoney;
    discount_total: ApiMoney;
    fees_total: ApiMoney;
    total: ApiMoney;
    currency: string;
    prices_include_tax: boolean;
    customer_note: string | null;
    is_test: boolean;
    submitted_at: string;
    tracking_token: string;
    /** Motif de refus ou d'annulation (R107). */
    status_reason: string | null;
    version: number;
    /** Canal temps réel privé de cette commande (R99). */
    realtime_channel: string;
}

/** Ligne refusée par le serveur (R71). */
export interface LineViolation {
    index: number;
    product_id: string;
    reason: string;
    group?: string;
}
