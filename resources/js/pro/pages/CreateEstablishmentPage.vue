<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { apiFetch } from '@shared/api';
import EstablishmentFields from '../components/EstablishmentFields.vue';
import FormField from '../components/FormField.vue';
import { useSubmit } from '../composables/useSubmit';
import type { Establishment, EstablishmentForm } from '../types';

const { t } = useI18n();
const router = useRouter();
const { busy, message, run, errorFor } = useSubmit();

const form = ref<EstablishmentForm>({
    name: '',
    type: 'restaurant',
    country: '',
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'Africa/Douala',
    currency: 'XAF',
    locale: 'fr',
    address: '',
    phone: '',
});
const organizationName = ref('');

async function submit(): Promise<void> {
    const { address, phone, country, ...rest } = form.value;
    const result = await run(() =>
        apiFetch<{ data: Establishment }>('/establishments', {
            method: 'POST',
            body: {
                ...rest,
                address: address || null,
                phone: phone || null,
                country: country || null,
                organization_name: organizationName.value || null,
            },
        }),
    );
    if (result) await router.replace(`/etablissements/${result.data.id}`);
}
</script>

<template>
    <section class="card mx-auto max-w-2xl">
        <h1 class="text-2xl font-semibold">{{ t('pro.establishments.createTitle') }}</h1>
        <p class="mt-1 mb-5 text-sm text-stone-600">{{ t('pro.establishments.createHint') }}</p>
        <form class="space-y-5" novalidate @submit.prevent="submit">
            <p v-if="message" class="alert-error" role="alert">{{ message }}</p>
            <EstablishmentFields v-model="form" :error-for="errorFor" />
            <FormField
                v-slot="f"
                :label="t('pro.establishments.organizationName')"
                :hint="t('pro.establishments.organizationNameHint')"
                :error="errorFor('organization_name')"
                optional
            >
                <input :id="f.id" v-model="organizationName" class="input" :aria-invalid="f.invalid" />
            </FormField>
            <div class="flex justify-end gap-3">
                <RouterLink to="/" class="btn-secondary">{{ t('common.cancel') }}</RouterLink>
                <button type="submit" class="btn-primary" :disabled="busy">{{ t('pro.establishments.create') }}</button>
            </div>
        </form>
    </section>
</template>
