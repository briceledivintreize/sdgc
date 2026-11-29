import { inject, provide, type InjectionKey, type Ref } from 'vue';
import type { Establishment } from '../types';

export interface EstablishmentContext {
    establishment: Ref<Establishment | null>;
    can: (permission: string) => boolean;
    reload: () => Promise<void>;
}

const key: InjectionKey<EstablishmentContext> = Symbol('establishment');

export function provideEstablishment(context: EstablishmentContext): void {
    provide(key, context);
}

/**
 * Établissement courant et permissions de l'utilisateur. L'interface masque les
 * actions non autorisées, mais c'est le serveur qui fait autorité (§17).
 */
export function useEstablishment(): EstablishmentContext {
    const context = inject(key);
    if (!context) throw new Error('useEstablishment() hors d’un établissement.');
    return context;
}
