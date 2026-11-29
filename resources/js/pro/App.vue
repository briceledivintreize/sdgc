<script setup lang="ts">
import ConnectionBadge from '@shared/components/ConnectionBadge.vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { useAuthStore } from './stores/auth';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();

async function logout(): Promise<void> {
    await auth.logout().catch(() => undefined);
    await router.push({ name: 'login' });
}
</script>

<template>
    <div class="flex min-h-dvh flex-col">
        <header
            class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white px-4 py-3 sm:px-6"
        >
            <RouterLink to="/" class="text-lg font-semibold">{{ t('pro.title') }}</RouterLink>
            <div class="flex items-center gap-3">
                <ConnectionBadge />
                <template v-if="auth.user">
                    <span class="hidden text-sm text-stone-600 sm:inline" data-testid="current-user">{{
                        auth.user.name
                    }}</span>
                    <button type="button" class="btn-secondary" @click="logout">{{ t('pro.logout') }}</button>
                </template>
            </div>
        </header>
        <main class="mx-auto w-full max-w-5xl flex-1 p-4 sm:p-6">
            <RouterView />
        </main>
    </div>
</template>
