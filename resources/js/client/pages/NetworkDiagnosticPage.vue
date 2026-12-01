<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { readRealtimeConfig } from '@shared/realtime';
import {
    clockSkewMs,
    formatReport,
    isConnectionEstablished,
    median,
    realtimeSocketUrl,
    type CheckResult,
} from '../diagnostics';

/**
 * Diagnostic réseau du prototype Edge (docs/16 R194) : à ouvrir sur chaque téléphone du
 * Wi-Fi de l'établissement. Contrôles techniques seulement : aucune donnée métier lue,
 * rien n'est envoyé ; le rapport est copié par le testeur.
 */
const { t } = useI18n();
const results = ref<CheckResult[]>([]);
const running = ref(false);
const copied = ref(false);
const report = ref('');

const withTimeout = <T,>(promise: Promise<T>, ms: number): Promise<T> =>
    Promise.race([promise, new Promise<T>((_, reject) => setTimeout(() => reject(new Error('timeout')), ms))]);

async function checkApi(): Promise<CheckResult[]> {
    const latencies: number[] = [];
    let role = '';
    let skew: number | null = null;

    for (let i = 0; i < 5; i++) {
        const sentAt = Date.now();
        try {
            const response = await withTimeout(fetch('/api/v1/system/status', { cache: 'no-store' }), 5000);
            const receivedAt = Date.now();
            if (!response.ok) throw new Error(String(response.status));
            const body = (await response.json()) as { node_role?: string; server_time?: string };
            latencies.push(receivedAt - sentAt);
            role = body.node_role ?? '';
            if (body.server_time) skew = clockSkewMs(body.server_time, sentAt, receivedAt);
        } catch {
            return [
                { key: 'api', status: 'failed', detail: t('client.diagnostic.apiFailed') },
                { key: 'clock', status: 'skipped', detail: t('client.diagnostic.notMeasured') },
            ];
        }
    }

    const seconds = skew === null ? null : Math.round(skew / 1000);
    return [
        { key: 'api', status: 'ok', detail: t('client.diagnostic.apiOk', { role, ms: median(latencies) ?? 0 }) },
        seconds === null
            ? { key: 'clock', status: 'skipped', detail: t('client.diagnostic.notMeasured') }
            : {
                  key: 'clock',
                  status: Math.abs(seconds) <= 120 ? 'ok' : 'failed',
                  detail: t('client.diagnostic.clock', { seconds }),
              },
    ];
}

async function checkServiceWorker(): Promise<CheckResult> {
    if (!('serviceWorker' in navigator)) {
        return { key: 'service_worker', status: 'failed', detail: t('client.diagnostic.swUnsupported') };
    }
    if (!window.isSecureContext) {
        return { key: 'service_worker', status: 'failed', detail: t('client.diagnostic.swNeedsHttps') };
    }
    try {
        // L'application client enregistre son service worker au chargement (docs/12 R146).
        await withTimeout(navigator.serviceWorker.ready, 8000);
        return { key: 'service_worker', status: 'ok', detail: t('client.diagnostic.swOk') };
    } catch {
        return { key: 'service_worker', status: 'failed', detail: t('client.diagnostic.swFailed') };
    }
}

function checkRealtime(): Promise<CheckResult> {
    const config = readRealtimeConfig();
    if (!config) {
        return Promise.resolve({ key: 'realtime', status: 'skipped', detail: t('client.diagnostic.rtNotConfigured') });
    }
    return new Promise((resolve) => {
        const startedAt = Date.now();
        let socket: WebSocket;
        const done = (result: CheckResult) => {
            clearTimeout(timer);
            socket.close();
            resolve(result);
        };
        const timer = setTimeout(
            () => done({ key: 'realtime', status: 'failed', detail: t('client.diagnostic.rtTimeout') }),
            8000,
        );
        try {
            socket = new WebSocket(realtimeSocketUrl(config));
        } catch {
            clearTimeout(timer);
            resolve({ key: 'realtime', status: 'failed', detail: t('client.diagnostic.rtFailed') });
            return;
        }
        socket.onmessage = (event: MessageEvent<string>) => {
            if (isConnectionEstablished(event.data)) {
                done({
                    key: 'realtime',
                    status: 'ok',
                    detail: t('client.diagnostic.rtOk', { ms: Date.now() - startedAt }),
                });
            }
        };
        socket.onerror = () => done({ key: 'realtime', status: 'failed', detail: t('client.diagnostic.rtFailed') });
    });
}

function checkStorage(): CheckResult {
    try {
        localStorage.setItem('sgdc.diagnostic', '1');
        const ok = localStorage.getItem('sgdc.diagnostic') === '1';
        localStorage.removeItem('sgdc.diagnostic');
        return {
            key: 'storage',
            status: ok ? 'ok' : 'failed',
            detail: t(ok ? 'client.diagnostic.storageOk' : 'client.diagnostic.storageFailed'),
        };
    } catch {
        return { key: 'storage', status: 'failed', detail: t('client.diagnostic.storageFailed') };
    }
}

function checkNetwork(): CheckResult {
    const connection = (navigator as Navigator & { connection?: { effectiveType?: string } }).connection;
    return {
        key: 'network',
        status: navigator.onLine ? 'ok' : 'failed',
        detail: t('client.diagnostic.network', {
            online: navigator.onLine ? t('client.diagnostic.yes') : t('client.diagnostic.no'),
            type: connection?.effectiveType ?? '?',
        }),
    };
}

async function run(): Promise<void> {
    running.value = true;
    copied.value = false;
    results.value = [
        {
            key: 'origin',
            status: window.isSecureContext ? 'ok' : 'failed',
            detail: t(window.isSecureContext ? 'client.diagnostic.originSecure' : 'client.diagnostic.originInsecure', {
                origin: location.origin,
            }),
        },
    ];
    results.value.push(...(await checkApi()));
    results.value.push(await checkServiceWorker());
    results.value.push(await checkRealtime());
    results.value.push(checkStorage(), checkNetwork());
    report.value = formatReport(results.value, { at: new Date(), userAgent: navigator.userAgent, url: location.href });
    running.value = false;
}

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(report.value);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

onMounted(run);
</script>

<template>
    <section class="flex flex-1 flex-col gap-4 py-6" data-testid="network-diagnostic">
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
            <h1 class="text-xl font-semibold">{{ t('client.diagnostic.title') }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ t('client.diagnostic.intro') }}</p>
        </div>

        <ul class="divide-y divide-stone-100 rounded-2xl bg-white ring-1 ring-stone-200">
            <li
                v-for="r in results"
                :key="r.key"
                class="flex items-start justify-between gap-3 p-4"
                :data-check="r.key"
                :data-status="r.status"
                data-testid="diagnostic-check"
            >
                <span class="min-w-0">
                    <span class="block font-medium">{{ t(`client.diagnostic.checks.${r.key}`) }}</span>
                    <span class="block text-sm break-words text-stone-600">{{ r.detail }}</span>
                </span>
                <span
                    :class="[
                        'shrink-0 rounded-full px-2 text-sm font-semibold',
                        r.status === 'ok'
                            ? 'bg-emerald-100 text-emerald-900'
                            : r.status === 'failed'
                              ? 'bg-red-100 text-red-900'
                              : 'bg-stone-100 text-stone-700',
                    ]"
                    >{{ t(`client.diagnostic.status.${r.status}`) }}</span
                >
            </li>
        </ul>
        <p v-if="running" class="text-center text-stone-600" role="status">{{ t('client.diagnostic.running') }}</p>

        <div v-else class="flex flex-wrap justify-center gap-3">
            <button
                type="button"
                class="min-h-11 rounded-xl bg-teal-700 px-4 font-semibold text-white"
                data-testid="diagnostic-copy"
                @click="copy"
            >
                {{ copied ? t('client.diagnostic.copied') : t('client.diagnostic.copy') }}
            </button>
            <button
                type="button"
                class="min-h-11 px-4 text-teal-800 underline"
                data-testid="diagnostic-rerun"
                @click="run"
            >
                {{ t('client.diagnostic.rerun') }}
            </button>
        </div>
        <pre
            v-if="report"
            class="overflow-x-auto rounded-xl bg-stone-900 p-3 text-xs whitespace-pre-wrap text-stone-100"
            data-testid="diagnostic-report"
            >{{ report }}</pre>
    </section>
</template>
