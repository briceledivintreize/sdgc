<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { countryDefaults, sortedCountries } from '@shared/countries';
import FormField from './FormField.vue';
import type { EstablishmentForm, EstablishmentType } from '../types';

/** Champs de la fiche établissement, partagés entre création et modification. */
defineProps<{ errorFor: (field: string) => string | undefined }>();
const form = defineModel<EstablishmentForm>({ required: true });
const { t, locale } = useI18n();
const countries = computed(() => sortedCountries(locale.value));

/** D2 : choisir un pays propose sa devise et son fuseau horaire, qui restent modifiables. */
function pickCountry(code: string): void {
    form.value.country = code;
    const defaults = countryDefaults(code);
    if (!defaults) return;
    form.value.currency = defaults.currency;
    form.value.timezone = defaults.timezone;
}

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
    'CVE',
    'GMD',
    'LRD',
    'MRU',
    'SLE',
    'KES',
    'CDF',
    'TND',
];
const knownTimezones =
    typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : ['Africa/Lome', 'UTC'];
// Le fuseau retenu figure toujours dans la liste, même si le navigateur ne le connaît pas.
const timezones = computed(() =>
    knownTimezones.includes(form.value.timezone) ? knownTimezones : [form.value.timezone, ...knownTimezones],
);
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
        <FormField
            v-slot="f"
            :label="t('pro.fields.country')"
            :error="errorFor('country')"
            :hint="t('pro.fields.countryHint')"
            class="sm:col-span-2"
        >
            <select
                :id="f.id"
                :value="form.country"
                class="input"
                :aria-invalid="f.invalid"
                data-testid="establishment-country"
                @change="pickCountry(($event.target as HTMLSelectElement).value)"
            >
                <option value="">{{ t('pro.fields.countryOther') }}</option>
                <option v-for="c in countries" :key="c.code" :value="c.code">{{ c.name }}</option>
            </select>
        </FormField>
        <FormField v-slot="f" :label="t('pro.fields.currency')" :error="errorFor('currency')">
            <select
                :id="f.id"
                v-model="form.currency"
                class="input"
                :aria-invalid="f.invalid"
                data-testid="establishment-currency"
            >
                <option v-for="c in currencies" :key="c" :value="c">{{ c }}</option>
            </select>
        </FormField>
        <FormField v-slot="f" :label="t('pro.fields.timezone')" :error="errorFor('timezone')">
            <select
                :id="f.id"
                v-model="form.timezone"
                class="input"
                :aria-invalid="f.invalid"
                data-testid="establishment-timezone"
            >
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
