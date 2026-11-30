import { onBeforeUnmount, onMounted, ref } from 'vue';
import { apiFetch } from '@shared/api';
import { useLiveChannel, type LiveChannelOptions } from '@shared/realtime';

/** Événements du tableau et des postes (cahier §15.3 ; docs/09 §5). */
export const STAFF_EVENTS = [
    'OrderSubmitted',
    'OrderAccepted',
    'OrderStatusChanged',
    'OrderItemStatusChanged',
    'OrderPriorityChanged',
    'OrderLate',
    'DeliveryAssigned',
    'OrderDelivered',
    'OrderIssueReported',
    'OrderIssueResolved',
] as const;

/** Autorisation d'un canal privé par la session du personnel (R99). */
export function authorizeStaffChannel(channelName: string, socketId: string): Promise<{ auth: string }> {
    return apiFetch<{ auth: string }>('/broadcasting/auth', {
        method: 'POST',
        body: { socket_id: socketId, channel_name: channelName },
    });
}

export function useStaffLive(
    options: Omit<LiveChannelOptions, 'authorize' | 'events'> & { events?: readonly string[] },
) {
    return useLiveChannel({ ...options, events: options.events ?? STAFF_EVENTS, authorize: authorizeStaffChannel });
}

/** Horloge d'affichage des chronomètres, rafraîchie toutes les 15 secondes. */
export function useNow(intervalMs = 15_000) {
    const now = ref(new Date());
    let timer: ReturnType<typeof setInterval> | undefined;
    onMounted(() => {
        timer = setInterval(() => (now.value = new Date()), intervalMs);
    });
    onBeforeUnmount(() => clearInterval(timer));
    return now;
}
