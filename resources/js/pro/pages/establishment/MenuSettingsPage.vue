<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import FormField from '../../components/FormField.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { EstablishmentSettings, PreparationStation, StationType, TaxRule } from '../../types';

/** Postes de préparation (R55 à R57), taxes et mode TTC/HT (R58 à R61). */
const { t } = useI18n();
const { establishment, can } = useEstablishment();
const loader = useSubmit();
const acting = useSubmit();
const stationForm = useSubmit();
const taxForm = useSubmit();

const base = computed(() => `/establishments/${establishment.value?.id}`);
const stations = ref<PreparationStation[]>([]);
const taxes = ref<TaxRule[]>([]);
const settings = ref<EstablishmentSettings | null>(null);
const newStation = ref<{ name: string; station_type: StationType }>({ name: '', station_type: 'kitchen' });
const newTax = ref({ name: '', rate: '' });
const types: StationType[] = ['kitchen', 'bar', 'pastry', 'pickup', 'other'];

async function load(): Promise<void> {
    await loader.run(async () => {
        const [s, tx, st] = await Promise.all([
            apiFetch<{ data: PreparationStation[] }>(`${base.value}/preparation-stations`),
            apiFetch<{ data: TaxRule[] }>(`${base.value}/tax-rules`),
            apiFetch<{ data: EstablishmentSettings }>(`${base.value}/settings`),
        ]);
        stations.value = s.data;
        taxes.value = tx.data;
        settings.value = st.data;
    });
}

onMounted(load);

async function act(action: () => Promise<unknown>): Promise<void> {
    await acting.run(action);
    await load();
}

async function addStation(): Promise<void> {
    await stationForm.run(() =>
        apiFetch(`${base.value}/preparation-stations`, { method: 'POST', body: newStation.value }),
    );
    if (!stationForm.message.value && Object.keys(stationForm.fieldErrors.value).length === 0) {
        newStation.value = { name: '', station_type: newStation.value.station_type };
        await load();
    }
}

async function addTax(): Promise<void> {
    await taxForm.run(() => apiFetch(`${base.value}/tax-rules`, { method: 'POST', body: newTax.value }));
    if (!taxForm.message.value && Object.keys(taxForm.fieldErrors.value).length === 0) {
        newTax.value = { name: '', rate: '' };
        await load();
    }
}

const setPriceMode = (include: boolean) =>
    act(() =>
        apiFetch(`${base.value}/settings`, { method: 'PATCH', body: { pricing: { prices_include_tax: include } } }),
    );
</script>

<template>
    <div class="space-y-6">
        <RouterLink :to="{ name: 'establishment.menu' }" class="text-sm text-teal-800 underline"
            >← {{ t('pro.nav.menu') }}</RouterLink
        >
        <p v-if="loader.message.value" class="alert-error" role="alert">{{ loader.message.value }}</p>
        <p v-if="acting.message.value" class="alert-error" role="alert">{{ acting.message.value }}</p>

        <!-- Postes -->
        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ t('pro.menu.stationsTitle') }}</h2>
            <p class="hint">{{ t('pro.menu.stationsHint') }}</p>
            <ul class="divide-y divide-stone-200" data-testid="stations">
                <li v-for="s in stations" :key="s.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>
                        <strong>{{ s.name }}</strong>
                        <span class="text-sm text-stone-600">
                            · {{ t(`pro.menu.stationTypes.${s.station_type}`) }}</span
                        >
                        <span v-if="s.is_default" class="badge ml-2 bg-teal-100 text-teal-900">{{
                            t('pro.menu.default')
                        }}</span>
                    </span>
                    <span v-if="can('catalog.manage')" class="flex gap-2">
                        <button
                            v-if="!s.is_default"
                            type="button"
                            class="btn-secondary"
                            @click="
                                act(() =>
                                    apiFetch(`${base}/preparation-stations/${s.id}`, {
                                        method: 'PATCH',
                                        body: { is_default: true },
                                    }),
                                )
                            "
                        >
                            {{ t('pro.menu.makeDefault') }}
                        </button>
                        <button
                            v-if="!s.is_default"
                            type="button"
                            class="btn-danger"
                            @click="act(() => apiFetch(`${base}/preparation-stations/${s.id}`, { method: 'DELETE' }))"
                        >
                            {{ t('pro.menu.delete') }}
                        </button>
                    </span>
                </li>
            </ul>
            <form
                v-if="can('catalog.manage')"
                class="flex flex-wrap items-end gap-3"
                novalidate
                @submit.prevent="addStation"
            >
                <FormField
                    v-slot="f"
                    :label="t('pro.menu.stationName')"
                    :error="stationForm.errorFor('name')"
                    class="min-w-48 flex-1"
                >
                    <input :id="f.id" v-model="newStation.name" class="input" required :aria-invalid="f.invalid" />
                </FormField>
                <FormField v-slot="f" :label="t('pro.menu.stationType')">
                    <select :id="f.id" v-model="newStation.station_type" class="input">
                        <option v-for="ty in types" :key="ty" :value="ty">
                            {{ t(`pro.menu.stationTypes.${ty}`) }}
                        </option>
                    </select>
                </FormField>
                <button type="submit" class="btn-secondary" :disabled="stationForm.busy.value">
                    {{ t('pro.menu.addStation') }}
                </button>
                <p v-if="stationForm.message.value" class="alert-error w-full" role="alert">
                    {{ stationForm.message.value }}
                </p>
            </form>
        </section>

        <!-- Taxes -->
        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ t('pro.menu.taxesTitle') }}</h2>
            <p class="hint">{{ t('pro.menu.taxesHint') }}</p>

            <fieldset v-if="settings" class="space-y-1" :disabled="!can('taxes.manage')">
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        type="radio"
                        name="price-mode"
                        class="size-5"
                        :checked="settings.pricing.prices_include_tax"
                        @change="setPriceMode(true)"
                    />
                    {{ t('pro.menu.pricesIncludeTax') }}
                </label>
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        type="radio"
                        name="price-mode"
                        class="size-5"
                        :checked="!settings.pricing.prices_include_tax"
                        @change="setPriceMode(false)"
                    />
                    {{ t('pro.menu.pricesExcludeTax') }}
                </label>
            </fieldset>

            <ul class="divide-y divide-stone-200" data-testid="taxes">
                <li v-for="tx in taxes" :key="tx.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>
                        <strong>{{ tx.name }}</strong> · {{ tx.rate }} %
                        <span v-if="tx.is_default" class="badge ml-2 bg-teal-100 text-teal-900">{{
                            t('pro.menu.default')
                        }}</span>
                        <span v-if="tx.status === 'inactive'" class="badge ml-2">{{ t('pro.menu.archived') }}</span>
                    </span>
                    <span v-if="can('taxes.manage') && tx.status === 'active'" class="flex gap-2">
                        <button
                            v-if="!tx.is_default"
                            type="button"
                            class="btn-secondary"
                            @click="
                                act(() =>
                                    apiFetch(`${base}/tax-rules/${tx.id}`, {
                                        method: 'PATCH',
                                        body: { is_default: true },
                                    }),
                                )
                            "
                        >
                            {{ t('pro.menu.makeDefault') }}
                        </button>
                        <button
                            v-if="!tx.is_default"
                            type="button"
                            class="btn-secondary"
                            @click="
                                act(() =>
                                    apiFetch(`${base}/tax-rules/${tx.id}`, {
                                        method: 'PATCH',
                                        body: { status: 'inactive' },
                                    }),
                                )
                            "
                        >
                            {{ t('pro.menu.archive') }}
                        </button>
                    </span>
                </li>
            </ul>
            <form v-if="can('taxes.manage')" class="flex flex-wrap items-end gap-3" novalidate @submit.prevent="addTax">
                <FormField
                    v-slot="f"
                    :label="t('pro.menu.taxName')"
                    :error="taxForm.errorFor('name')"
                    class="min-w-48 flex-1"
                >
                    <input :id="f.id" v-model="newTax.name" class="input" required :aria-invalid="f.invalid" />
                </FormField>
                <FormField v-slot="f" :label="t('pro.menu.taxRate')" :error="taxForm.errorFor('rate')">
                    <input
                        :id="f.id"
                        v-model="newTax.rate"
                        class="input w-28"
                        inputmode="decimal"
                        required
                        :aria-invalid="f.invalid"
                    />
                </FormField>
                <button type="submit" class="btn-secondary" :disabled="taxForm.busy.value">
                    {{ t('pro.menu.addTax') }}
                </button>
                <p v-if="taxForm.message.value" class="alert-error w-full" role="alert">{{ taxForm.message.value }}</p>
            </form>
        </section>
    </div>
</template>
