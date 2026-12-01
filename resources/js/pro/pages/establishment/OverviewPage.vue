<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import DashboardPanel from '../../components/DashboardPanel.vue';
import EstablishmentFields from '../../components/EstablishmentFields.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { Establishment, EstablishmentForm } from '../../types';

const { t } = useI18n();
const { establishment, can, reload } = useEstablishment();
const { busy, message, run, errorFor } = useSubmit();

const editing = ref(false);
const saved = ref(false);
const form = ref<EstablishmentForm | null>(null);

function startEdit(): void {
    const e = establishment.value;
    if (!e) return;
    form.value = {
        name: e.name,
        type: e.type,
        country: e.country ?? '',
        timezone: e.timezone,
        currency: e.currency,
        locale: e.locale,
        address: e.address ?? '',
        phone: e.phone ?? '',
    };
    saved.value = false;
    editing.value = true;
}

// R85 : ouverture possible seulement si un produit est en vente (le serveur le vérifie).
const acceptance = useSubmit();

async function setAcceptance(status: 'open' | 'paused'): Promise<void> {
    if (!establishment.value) return;
    const result = await acceptance.run(() =>
        apiFetch<{ data: Establishment }>(`/establishments/${establishment.value!.id}/order-acceptance`, {
            method: 'PUT',
            body: { status },
        }),
    );
    if (result) await reload();
}

async function save(): Promise<void> {
    if (!form.value || !establishment.value) return;
    const { address, phone, country, ...rest } = form.value;
    const result = await run(() =>
        apiFetch<{ data: Establishment }>(`/establishments/${establishment.value!.id}`, {
            method: 'PATCH',
            body: { ...rest, address: address || null, phone: phone || null, country: country || null },
        }),
    );
    if (result) {
        await reload();
        editing.value = false;
        saved.value = true;
    }
}
</script>

<template>
    <DashboardPanel v-if="establishment && can('reports.view')" class="mb-6" />
    <div v-if="establishment" class="card">
        <p v-if="saved" class="alert-success mb-4" role="status">{{ t('pro.overview.saved') }}</p>

        <form v-if="editing && form" class="space-y-5" novalidate @submit.prevent="save">
            <p v-if="message" class="alert-error" role="alert">{{ message }}</p>
            <EstablishmentFields v-model="form" :error-for="errorFor" />
            <div class="flex justify-end gap-3">
                <button type="button" class="btn-secondary" @click="editing = false">{{ t('common.cancel') }}</button>
                <button type="submit" class="btn-primary" :disabled="busy">{{ t('common.save') }}</button>
            </div>
        </form>

        <template v-else>
            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="label">{{ t('pro.fields.type') }}</dt>
                    <dd>{{ t(`pro.types.${establishment.type}`) }}</dd>
                </div>
                <div>
                    <dt class="label">{{ t('pro.fields.orders') }}</dt>
                    <dd data-testid="order-acceptance">
                        {{ t(`pro.orderAcceptance.${establishment.order_acceptance_status}`) }}
                    </dd>
                    <dd class="hint">
                        {{
                            establishment.order_acceptance_status === 'open'
                                ? t('pro.orderAcceptance.hintOpen')
                                : t('pro.orderAcceptance.hintPaused')
                        }}
                    </dd>
                    <dd v-if="can('orders.toggle_acceptance')" class="mt-2">
                        <button
                            v-if="establishment.order_acceptance_status === 'paused'"
                            type="button"
                            class="btn-primary"
                            :disabled="acceptance.busy.value"
                            data-testid="open-orders"
                            @click="setAcceptance('open')"
                        >
                            {{ t('pro.orderAcceptance.openAction') }}
                        </button>
                        <button
                            v-else
                            type="button"
                            class="btn-secondary"
                            :disabled="acceptance.busy.value"
                            data-testid="pause-orders"
                            @click="setAcceptance('paused')"
                        >
                            {{ t('pro.orderAcceptance.pauseAction') }}
                        </button>
                        <p v-if="acceptance.message.value" class="alert-error mt-2" role="alert">
                            {{ acceptance.message.value }}
                        </p>
                    </dd>
                </div>
                <div>
                    <dt class="label">{{ t('pro.fields.currency') }}</dt>
                    <dd>{{ establishment.currency }}</dd>
                </div>
                <div>
                    <dt class="label">{{ t('pro.fields.timezone') }}</dt>
                    <dd>{{ establishment.timezone }}</dd>
                </div>
                <div>
                    <dt class="label">{{ t('pro.fields.address') }}</dt>
                    <dd>{{ establishment.address ?? t('common.none') }}</dd>
                </div>
                <div>
                    <dt class="label">{{ t('pro.fields.phone') }}</dt>
                    <dd>{{ establishment.phone ?? t('common.none') }}</dd>
                </div>
            </dl>
            <div v-if="can('establishment.update')" class="mt-6 flex justify-end">
                <button type="button" class="btn-secondary" @click="startEdit">{{ t('pro.overview.edit') }}</button>
            </div>
        </template>
    </div>
</template>
