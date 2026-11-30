import { afterEach, describe, expect, it, vi } from 'vitest';
import { apiDownload, apiFetch, ApiError, NetworkError, readXsrfToken } from './api';

function jsonResponse(body: unknown, status = 200, contentType = 'application/json'): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': contentType } });
}

afterEach(() => {
    document.cookie = 'XSRF-TOKEN=; Max-Age=0; path=/';
});

describe('apiFetch', () => {
    it('préfixe /api/v1, envoie du JSON et le jeton CSRF sur une écriture', async () => {
        document.cookie = 'XSRF-TOKEN=jeton%3Dcsrf; path=/';
        const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse({ ok: true }));

        const result = await apiFetch<{ ok: boolean }>('/orders', { method: 'POST', body: { a: 1 } });

        expect(result).toEqual({ ok: true });
        const [url, init] = fetchMock.mock.calls[0]!;
        const headers = init?.headers as Record<string, string>;
        expect(url).toBe('/api/v1/orders');
        expect(init?.body).toBe('{"a":1}');
        expect(headers['Content-Type']).toBe('application/json');
        expect(headers['X-XSRF-TOKEN']).toBe('jeton=csrf');
    });

    it('obtient d’abord un cookie CSRF s’il manque, mais pas pour une lecture', async () => {
        const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async () => jsonResponse({ ok: true }));

        await apiFetch('/orders');
        expect(fetchMock.mock.calls.map((c) => c[0])).toEqual(['/api/v1/orders']);

        fetchMock.mockClear();
        await apiFetch('/orders', { method: 'POST', body: {} });
        expect(fetchMock.mock.calls.map((c) => c[0])).toEqual(['/sanctum/csrf-cookie', '/api/v1/orders']);
    });

    it('lit le cookie XSRF-TOKEN décodé', () => {
        expect(readXsrfToken('a=1; XSRF-TOKEN=abc%3D%3D; b=2')).toBe('abc==');
        expect(readXsrfToken('a=1')).toBeNull();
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

describe('apiDownload', () => {
    it('télécharge le fichier sous le nom donné par le serveur', async () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(
            new Response('﻿"a";"b"\r\n', {
                status: 200,
                headers: {
                    'Content-Type': 'text/csv',
                    'Content-Disposition': 'attachment; filename="sales-2026-11-30.csv"',
                },
            }),
        );
        URL.createObjectURL = vi.fn(() => 'blob:x');
        URL.revokeObjectURL = vi.fn();
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
            this: HTMLAnchorElement,
        ) {
            expect(this.download).toBe('sales-2026-11-30.csv');
            expect(this.href).toBe('blob:x');
        });

        await apiDownload('/establishments/e/exports/sales', 'sales.csv');

        expect(click).toHaveBeenCalledOnce();
    });

    it('ne produit aucun fichier quand le serveur refuse', async () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(
            jsonResponse({ type: 'about:blank', title: 'Interdit', status: 403, code: 'forbidden' }, 403),
        );
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click');

        await expect(apiDownload('/x', 'x.csv')).rejects.toBeInstanceOf(ApiError);
        expect(click).not.toHaveBeenCalled();
    });
});
