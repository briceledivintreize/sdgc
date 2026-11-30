<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { KdsStation, KdsStationsResponse } from '../../types';

/**
 * Postes de préparation accessibles (R97) et attribution du personnel (R98, team.manage).
 */
const { t } = useI18n();
const { establishment } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);

const stations = ref<KdsStation[]>([]);
const meta = ref<KdsStationsResponse['meta'] | null>(null);
const members = ref<Record<string, string[]>>({});
const savedFor = ref<string | null>(null);
const load = useSubmit();
const save = useSubmit();

async function refresh(): Promise<void> {
    const result = await load.run(() => apiFetch<KdsStationsResponse>(`${base.value}/kds/stations`));
    if (!result) return;
    stations.value = result.data;
    meta.value = result.meta;
    members.value = Object.fromEntries(result.data.map((s) => [s.id, [...(s.member_ids ?? [])]]));
}

async function saveMembers(station: KdsStation): Promise<void> {
    savedFor.value = null;
    const result = await save.run(() =>
        apiFetch(`${base.value}/kds/stations/${station.id}/members`, {
            method: 'PUT',
            body: { user_ids: members.value[station.id] ?? [] },
        }),
    );
    if (result !== undefined) {
        savedFor.value = station.id;
        await refresh();
    }
}

onMounted(refresh);
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">{{ t('pro.kds.title') }}</h2>
            <RouterLink :to="{ name: 'establishment.orders' }" class="btn-secondary">{{
                t('pro.orders.board')
            }}</RouterLink>
        </div>
        <p v-if="load.message.value" class="alert-error" role="alert">{{ load.message.value }}</p>
        <p
            v-if="meta && stations.filter((s) => s.can_view).length === 0"
            class="card text-stone-700"
            data-testid="no-station"
        >
            {{ t('pro.kds.none') }}
        </p>
        <p v-else class="hint">{{ t('pro.kds.choose') }}</p>

        <div class="grid gap-4 md:grid-cols-2">
            <section
                v-for="station in stations"
                :key="station.id"
                class="card space-y-3"
                :data-testid="`station-${station.name}`"
            >
                <div class="flex items-center justify-between gap-3">
                    <h3 class="text-lg font-semibold">{{ station.name }}</h3>
                    <RouterLink
                        v-if="station.can_view"
                        :to="{ name: 'establishment.kds', params: { stationId: station.id } }"
                        class="btn-primary"
                        data-testid="open-station"
                    >
                        {{ t('pro.kds.open') }}
                    </RouterLink>
                </div>
                <p v-if="station.can_view && !station.can_operate" class="hint">{{ t('pro.kds.readOnly') }}</p>

                <fieldset v-if="meta?.can_manage_members" class="space-y-2">
                    <legend class="label">{{ t('pro.kds.members') }}</legend>
                    <p class="hint">{{ t('pro.kds.membersHint') }}</p>
                    <label v-for="m in meta.members" :key="m.user_id" class="flex min-h-11 items-center gap-3">
                        <input v-model="members[station.id]" type="checkbox" class="size-5" :value="m.user_id" />
                        {{ m.name }}
                    </label>
                    <div class="flex items-center justify-end gap-3">
                        <span v-if="savedFor === station.id" class="text-sm text-emerald-800" role="status">{{
                            t('pro.kds.membersSaved')
                        }}</span>
                        <button
                            type="button"
                            class="btn-secondary"
                            :disabled="save.busy.value"
                            @click="saveMembers(station)"
                        >
                            {{ t('pro.kds.saveMembers') }}
                        </button>
                    </div>
                </fieldset>
            </section>
        </div>
        <p v-if="save.message.value" class="alert-error" role="alert">{{ save.message.value }}</p>
    </div>
</template>
