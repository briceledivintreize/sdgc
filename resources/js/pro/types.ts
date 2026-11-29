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
