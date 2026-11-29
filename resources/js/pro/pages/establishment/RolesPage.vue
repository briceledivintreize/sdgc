<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import FormField from '../../components/FormField.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { i18nKey, useSubmit } from '../../composables/useSubmit';
import type { Role } from '../../types';

const { t } = useI18n();
const { establishment, can } = useEstablishment();
const loader = useSubmit();
const saving = useSubmit();

const base = computed(() => `/establishments/${establishment.value?.id}/roles`);
const roles = ref<Role[]>([]);
const available = ref<string[]>([]);
const myPermissions = computed(() => establishment.value?.my_permissions ?? []);
const form = ref({ name: '', description: '', permissions: [] as string[] });

async function load(): Promise<void> {
    const result = await loader.run(() => apiFetch<{ data: Role[]; available_permissions: string[] }>(base.value));
    if (result) {
        roles.value = result.data;
        available.value = result.available_permissions;
    }
}

onMounted(load);

async function create(): Promise<void> {
    await saving.run(() =>
        apiFetch(base.value, {
            method: 'POST',
            body: {
                name: form.value.name,
                description: form.value.description || null,
                permissions: form.value.permissions,
            },
        }),
    );
    if (!saving.message.value && Object.keys(saving.fieldErrors.value).length === 0) {
        form.value = { name: '', description: '', permissions: [] };
        await load();
    }
}

async function remove(role: Role): Promise<void> {
    if (!window.confirm(t('pro.roles.confirmDelete', { name: role.name }))) return;
    await saving.run(() => apiFetch(`${base.value}/${role.id}`, { method: 'DELETE' }));
    if (!saving.message.value) await load();
}
</script>

<template>
    <div class="space-y-6">
        <p v-if="loader.message.value" class="alert-error" role="alert">{{ loader.message.value }}</p>
        <p v-if="saving.message.value" class="alert-error" role="alert">{{ saving.message.value }}</p>

        <section v-if="can('roles.manage')" class="card">
            <h2 class="text-lg font-semibold">{{ t('pro.roles.createTitle') }}</h2>
            <p class="mt-1 mb-4 text-sm text-stone-600">{{ t('pro.roles.createHint') }}</p>
            <form class="space-y-4" novalidate @submit.prevent="create">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField v-slot="f" :label="t('pro.fields.name')" :error="saving.errorFor('name')">
                        <input :id="f.id" v-model="form.name" class="input" required :aria-invalid="f.invalid" />
                    </FormField>
                    <FormField
                        v-slot="f"
                        :label="t('pro.roles.description')"
                        :error="saving.errorFor('description')"
                        optional
                    >
                        <input :id="f.id" v-model="form.description" class="input" :aria-invalid="f.invalid" />
                    </FormField>
                </div>
                <fieldset class="grid gap-1 sm:grid-cols-2">
                    <legend class="label">{{ t('pro.roles.permissions') }}</legend>
                    <label
                        v-for="p in available"
                        :key="p"
                        class="flex min-h-11 items-center gap-2 text-sm"
                        :class="{ 'opacity-50': !myPermissions.includes(p) }"
                    >
                        <input
                            v-model="form.permissions"
                            type="checkbox"
                            :value="p"
                            class="size-5"
                            :disabled="!myPermissions.includes(p)"
                        />
                        {{ t(`pro.permissions.${i18nKey(p)}`) }}
                    </label>
                </fieldset>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary" :disabled="saving.busy.value">
                        {{ t('pro.roles.create') }}
                    </button>
                </div>
            </form>
        </section>

        <section class="card">
            <h2 class="mb-4 text-lg font-semibold">{{ t('pro.roles.title') }}</h2>
            <ul class="divide-y divide-stone-200" data-testid="roles">
                <li v-for="r in roles" :key="r.id" class="flex flex-wrap items-start justify-between gap-3 py-3">
                    <div>
                        <p class="font-medium">
                            {{ r.name }}
                            <span class="badge ml-1">{{
                                r.is_system ? t('pro.roles.system') : t('pro.roles.custom')
                            }}</span>
                        </p>
                        <p v-if="r.description" class="text-sm text-stone-600">{{ r.description }}</p>
                        <ul class="mt-1 flex flex-wrap gap-1">
                            <li v-for="p in r.permissions" :key="p" class="badge">
                                {{ t(`pro.permissions.${i18nKey(p)}`) }}
                            </li>
                        </ul>
                    </div>
                    <button
                        v-if="!r.is_system && can('roles.manage')"
                        type="button"
                        class="btn-danger"
                        @click="remove(r)"
                    >
                        {{ t('pro.roles.delete') }}
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
