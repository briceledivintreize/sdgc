<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import FormField from '../components/FormField.vue';
import { useSubmit } from '../composables/useSubmit';
import { useAuthStore } from '../stores/auth';

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const { busy, message, run, errorFor } = useSubmit();

const identifier = ref('');
const password = ref('');

async function submit(): Promise<void> {
    const ok = await run(() => auth.login(identifier.value, password.value));
    if (ok === undefined && auth.user === null) return;
    // Chemin interne seulement : ni « //domaine », ni « /\domaine » (docs/17).
    const target = typeof route.query.redirect === 'string' ? route.query.redirect : '';
    const redirect = /^\/(?![/\\])/.test(target) ? target : '/';
    await router.replace(redirect);
}
</script>

<template>
    <section class="card mx-auto max-w-md">
        <h1 class="mb-5 text-2xl font-semibold">{{ t('pro.auth.loginTitle') }}</h1>
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <p v-if="message" class="alert-error" role="alert">{{ message }}</p>
            <FormField
                v-slot="f"
                :label="t('pro.auth.identifier')"
                :error="errorFor('identifier')"
                :hint="t('pro.auth.identifierHint')"
            >
                <input
                    :id="f.id"
                    v-model="identifier"
                    class="input"
                    autocomplete="username"
                    required
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                />
            </FormField>
            <FormField v-slot="f" :label="t('pro.auth.password')" :error="errorFor('password')">
                <input
                    :id="f.id"
                    v-model="password"
                    type="password"
                    class="input"
                    autocomplete="current-password"
                    required
                    :aria-invalid="f.invalid"
                />
            </FormField>
            <button type="submit" class="btn-primary w-full" :disabled="busy">{{ t('pro.auth.login') }}</button>
        </form>
        <p class="mt-5 text-sm text-stone-600">
            {{ t('pro.auth.noAccount') }}
            <RouterLink :to="{ name: 'register' }" class="font-semibold text-teal-800 underline">{{
                t('pro.auth.register')
            }}</RouterLink>
        </p>
    </section>
</template>
