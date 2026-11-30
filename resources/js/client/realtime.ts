import { apiFetch } from '@shared/api';

/** Canal de la session client (R122), autorisé par son cookie : une seule fonction, connexion partagée. */
export function authorizeCustomerChannel(channelName: string, socketId: string): Promise<{ auth: string }> {
    return apiFetch<{ auth: string }>('/public/realtime-auth', {
        method: 'POST',
        body: { socket_id: socketId, channel_name: channelName },
    });
}
