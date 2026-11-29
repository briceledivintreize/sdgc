import { describe, expect, it, vi } from 'vitest';
import { apiFetch, ApiError, NetworkError } from './api';

function jsonResponse(body: unknown, status = 200, contentType = 'application/json'): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': contentType } });
}

describe('apiFetch', () => {
    it('préfixe /api/v1 et envoie du JSON', async () => {
        const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse({ ok: true }));

        const result = await apiFetch<{ ok: boolean }>('/orders', { method: 'POST', body: { a: 1 } });

        expect(result).toEqual({ ok: true });
        const [url, init] = fetchMock.mock.calls[0]!;
        expect(url).toBe('/api/v1/orders');
        expect(init?.body).toBe('{"a":1}');
        expect((init?.headers as Record<string, string>)['Content-Type']).toBe('application/json');
    });

    it('transforme un problème RFC 9457 en ApiError avec son code métier', async () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(
            jsonResponse(
                {
                    type: 'urn:sgdc:problem:product_unavailable',
                    title: 'Règle',
                    status: 422,
                    code: 'product_unavailable',
                    detail: 'Indisponible',
                },
                422,
                'application/problem+json',
            ),
        );

        const error = await apiFetch('/orders').catch((e: unknown) => e);

        expect(error).toBeInstanceOf(ApiError);
        expect((error as ApiError).code).toBe('product_unavailable');
        expect((error as ApiError).status).toBe(422);
    });

    it('distingue un serveur injoignable (NetworkError) d’un refus du serveur', async () => {
        vi.spyOn(globalThis, 'fetch').mockRejectedValue(new TypeError('Failed to fetch'));

        await expect(apiFetch('/orders')).rejects.toBeInstanceOf(NetworkError);
    });

    it('produit une erreur générique si la réponse d’erreur n’est pas du JSON', async () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response('<html>Bad gateway</html>', { status: 502 }));

        const error = (await apiFetch('/x').catch((e: unknown) => e)) as ApiError;

        expect(error.code).toBe('server_error');
        expect(error.status).toBe(502);
    });
});
