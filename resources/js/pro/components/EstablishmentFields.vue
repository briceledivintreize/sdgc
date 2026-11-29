<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import FormField from './FormField.vue';
import type { EstablishmentForm, EstablishmentType } from '../types';

/** Champs de la fiche établissement, partagés entre création et modification. */
defineProps<{ errorFor: (field: string) => string | undefined }>();
const form = defineModel<EstablishmentForm>({ required: true });
const { t } = useI18n();

const types: EstablishmentType[] = [
    'restaurant',
    'bar',
    'lounge',
    'nightclub',
    'fast_food',
    'hotel',
    'cafe',
    'event',
    'other',
];
// Devises prises en charge par le serveur (App\Support\Money\Currency).
const currencies = [
    'XAF',
    'XOF',
    'GNF',
    'RWF',
    'EUR',
    'USD',
    'GBP',
    'CHF',
    'CAD',
    'MAD',
    'DZD',
    'NGN',
    'GHS',
    'KES',
    'CDF',
    'TND',
];
const timezones =
    typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : ['Africa/Douala', 'UTC'];
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <FormField v-slot="f" :label="t('pro.fields.name')" :error="errorFor('name')" class="sm:col-span-2">
            <input :id="f.id" v-model="form.name" class="input" required :aria-invalid="f.invalid" />
        </FormField>
        <FormField v-slot="f" :label="t('pro.fields.type')" :error="errorFor('type')">
            <select :id="f.id" v-model="form.type" class="input" :aria-invalid="f.invalid">
                <option v-for="type in types" :key="type" :value="type">{{ t(`pro.types.${type}`) }}</option>
            </select>
        </FormField>
        <FormField v-slot="f" :label="t('pro.fields.locale')" :error="errorFor('locale')">
            <select :id="f.id" v-model="form.locale" class="input" :aria-invalid="f.invalid">
                <option value="fr">{{ t('pro.locales.fr') }}</option>
                <option value="en">{{ t('pro.locales.en') }}</option>
            </select>
        </FormField>
        <FormField v-slot="f" :label="t('pro.fields.currency')" :error="errorFor('currency')">
            <select :id="f.id" v-model="form.currency" class="input" :aria-invalid="f.invalid">
                <option v-for="c in currencies" :key="c" :value="c">{{ c }}</option>
            </select>
        </FormField>
        <FormField v-slot="f" :label="t('pro.fields.timezone')" :error="errorFor('timezone')">
            <select :id="f.id" v-model="form.timezone" class="input" :aria-invalid="f.invalid">
                <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
            </select>
        </FormField>
        <FormField
            v-slot="f"
            :label="t('pro.fields.address')"
            :error="errorFor('address')"
            optional
            class="sm:col-span-2"
        >
            <input
                :id="f.id"
                v-model="form.address"
                class="input"
                autocomplete="street-address"
                :aria-invalid="f.invalid"
            />
        </FormField>
        <FormField
            v-slot="f"
            :label="t('pro.fields.phone')"
            :error="errorFor('phone')"
            :hint="t('pro.auth.identifierHint')"
            optional
        >
            <input
                :id="f.id"
                v-model="form.phone"
                class="input"
                type="tel"
                autocomplete="tel"
                :aria-invalid="f.invalid"
            />
        </FormField>
    </div>
</template>
