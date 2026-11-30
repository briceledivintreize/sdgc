<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

/**
 * Bandeau de connexion (docs/12-pwa-reseau.md R155) : hors ligne, il dit ce que cela
 * implique ; au retour du réseau, il l'annonce quelques secondes.
 */
const { t } = useI18n();
const offline = ref(!navigator.onLine);
const back = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

const onOffline = () => {
    offline.value = true;
    back.value = false;
};
const onOnline = () => {
    offline.value = false;
    back.value = true;
    clearTimeout(timer);
    timer = setTimeout(() => (back.value = false), 10_000);
};

onMounted(() => {
    window.addEventListener('offline', onOffline);
    window.addEventListener('online', onOnline);
});
onBeforeUnmount(() => {
    window.removeEventListener('offline', onOffline);
    window.removeEventListener('online', onOnline);
    clearTimeout(timer);
});
</script>

<template>
    <p
        v-if="offline"
        class="mt-2 rounded-xl bg-amber-100 p-3 text-sm text-amber-950"
        role="alert"
        data-testid="offline-notice"
    >
        {{ t('client.offline.notice') }}
    </p>
    <p
        v-else-if="back"
        class="mt-2 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900"
        role="status"
        data-testid="online-again"
    >
        {{ t('client.offline.back') }}
    </p>
</template>
