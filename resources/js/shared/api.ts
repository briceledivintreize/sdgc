/**
 * Client HTTP de l'API /api/v1.
 *
 * Distingue clairement deux situations (cahier §0.1 r.8, §12.2) :
 *  - ApiError     : le serveur a répondu et refusé (problème RFC 9457) ;
 *  - NetworkError : le serveur n'a PAS été joint. Rien ne doit alors être présenté
 *                   comme enregistré.
 */

export interface ProblemDetails {
    type: string;
    title: string;
    status: number;
    code: string;
    detail?: string;
    errors?: Record<string, string[]>;
    context?: Record<string, unknown>;
}

export class ApiError extends Error {
    readonly status: number;
    readonly code: string;
    readonly problem: ProblemDetails;

    constructor(problem: ProblemDetails) {
        super(problem.detail ?? problem.title);
        this.name = 'ApiError';
        this.status = problem.status;
        this.code = problem.code;
        this.problem = problem;
    }
}

export class NetworkError extends Error {
    constructor(cause?: unknown) {
        super('Le serveur est injoignable.');
        this.name = 'NetworkError';
        this.cause = cause;
    }
}

export interface ApiRequestOptions extends Omit<RequestInit, 'body'> {
    body?: unknown;
    timeoutMs?: number;
}

export const API_BASE = '/api/v1';

const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

/** Jeton CSRF déposé par Laravel dans le cookie XSRF-TOKEN (Sanctum SPA). */
export function readXsrfToken(cookies: string = document.cookie): string | null {
    const match = cookies.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : null;
}

async function ensureCsrfCookie(): Promise<void> {
    if (readXsrfToken() !== null) return;
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    } catch (error) {
        throw new NetworkError(error);
    }
}

export async function apiFetch<T>(path: string, options: ApiRequestOptions = {}, retried = false): Promise<T> {
    const { body, timeoutMs = 10_000, headers, ...init } = options;
    const method = (init.method ?? 'GET').toUpperCase();
    const mutating = !SAFE_METHODS.includes(method);

    if (mutating) await ensureCsrfCookie();

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    const xsrf = mutating ? readXsrfToken() : null;

    let response: Response;
    try {
        response = await fetch(`${API_BASE}${path}`, {
            credentials: 'same-origin',
            ...init,
            method,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
                ...(xsrf !== null ? { 'X-XSRF-TOKEN': xsrf } : {}),
                ...headers,
            },
            body: body !== undefined ? JSON.stringify(body) : undefined,
            signal: init.signal ?? controller.signal,
        });
    } catch (error) {
        throw new NetworkError(error);
    } finally {
        clearTimeout(timer);
    }

    // Jeton CSRF expiré (419) : on en obtient un nouveau et on réessaie une seule fois.
    if (response.status === 419 && mutating && !retried) {
        document.cookie = 'XSRF-TOKEN=; Max-Age=0; path=/';
        return apiFetch<T>(path, options, true);
    }

    if (!response.ok) {
        throw new ApiError(await readProblem(response));
    }

    if (response.status === 204) {
        return undefined as T;
    }

    return (await response.json()) as T;
}

async function readProblem(response: Response): Promise<ProblemDetails> {
    try {
        const data = (await response.json()) as Partial<ProblemDetails>;
        if (typeof data.code === 'string' && typeof data.status === 'number') {
            return data as ProblemDetails;
        }
    } catch {
        // Réponse non JSON : traitée ci-dessous.
    }

    return {
        type: 'about:blank',
        title: response.statusText || 'Erreur',
        status: response.status,
        code: response.status >= 500 ? 'server_error' : 'http_error',
    };
}

/**
 * Téléchargement d'un fichier produit par l'API (exports CSV, R170). Mêmes erreurs
 * que apiFetch : un refus du serveur n'est jamais présenté comme un fichier.
 */
export async function apiDownload(path: string, fallbackName: string): Promise<void> {
    let response: Response;
    try {
        response = await fetch(`${API_BASE}${path}`, {
            credentials: 'same-origin',
            headers: { Accept: 'text/csv, application/problem+json', 'X-Requested-With': 'XMLHttpRequest' },
        });
    } catch (error) {
        throw new NetworkError(error);
    }

    if (!response.ok) {
        throw new ApiError(await readProblem(response));
    }

    const disposition = response.headers.get('Content-Disposition') ?? '';
    const name = /filename="([^"]+)"/.exec(disposition)?.[1] ?? fallbackName;
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1_000);
}
