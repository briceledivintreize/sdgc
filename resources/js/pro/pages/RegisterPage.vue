<script setup lang="ts">
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import FormField from '../components/FormField.vue';
import { useSubmit } from '../composables/useSubmit';
import { useAuthStore } from '../stores/auth';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const { busy, message, run, errorFor } = useSubmit();

const form = reactive({ name: '', identifier: '', password: '', password_confirmation: '' });

async function submit(): Promise<void> {
    await run(() => auth.register({ ...form }));
    if (auth.user) await router.replace({ name: 'establishments.create' });
}
</script>

<template>
    <section class="card mx-auto max-w-md">
        <h1 class="mb-5 text-2xl font-semibold">{{ t('pro.auth.registerTitle') }}</h1>
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <p v-if="message" class="alert-error" role="alert">{{ message }}</p>
            <FormField v-slot="f" :label="t('pro.auth.name')" :error="errorFor('name')">
                <input
                    :id="f.id"
                    v-model="form.name"
                    class="input"
                    autocomplete="name"
                    required
                    :aria-invalid="f.invalid"
                />
            </FormField>
            <FormField
                v-slot="f"
                :label="t('pro.auth.identifier')"
                :error="errorFor('identifier')"
                :hint="t('pro.auth.identifierHint')"
            >
                <input
                    :id="f.id"
                    v-model="form.identifier"
                    class="input"
                    autocomplete="username"
                    required
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                />
            </FormField>
            <FormField
                v-slot="f"
                :label="t('pro.auth.password')"
                :error="errorFor('password')"
                :hint="t('pro.auth.passwordHint')"
            >
                <input
                    :id="f.id"
                    v-model="form.password"
                    type="password"
                    class="input"
                    autocomplete="new-password"
                    required
                    :aria-invalid="f.invalid"
                />
            </FormField>
            <FormField v-slot="f" :label="t('pro.auth.passwordConfirmation')">
                <input
                    :id="f.id"
                    v-model="form.password_confirmation"
                    type="password"
                    class="input"
                    autocomplete="new-password"
                    required
                />
            </FormField>
            <button type="submit" class="btn-primary w-full" :disabled="busy">{{ t('pro.auth.register') }}</button>
        </form>
        <p class="mt-5 text-sm text-stone-600">
            {{ t('pro.auth.hasAccount') }}
            <RouterLink :to="{ name: 'login' }" class="font-semibold text-teal-800 underline">{{
                t('pro.auth.login')
            }}</RouterLink>
        </p>
    </section>
</template>
