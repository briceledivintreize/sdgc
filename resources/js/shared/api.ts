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

export async function apiFetch<T>(path: string, options: ApiRequestOptions = {}): Promise<T> {
    const { body, timeoutMs = 10_000, headers, ...init } = options;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);

    let response: Response;
    try {
        response = await fetch(`${API_BASE}${path}`, {
            credentials: 'same-origin',
            ...init,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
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
