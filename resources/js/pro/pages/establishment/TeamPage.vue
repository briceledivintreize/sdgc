<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import FormField from '../../components/FormField.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import { useAuthStore } from '../../stores/auth';
import type { CreatedInvitation, Member, PendingInvitation, Role } from '../../types';

const { t, d } = useI18n();
const auth = useAuthStore();
const { establishment, can } = useEstablishment();
const loader = useSubmit();
const inviting = useSubmit();
const acting = useSubmit();

const base = computed(() => `/establishments/${establishment.value?.id}`);
const members = ref<Member[]>([]);
const roles = ref<Role[]>([]);
const pending = ref<PendingInvitation[]>([]);

const invite = ref({ identifier: '', role_id: '' });
const lastInvitation = ref<CreatedInvitation | null>(null);
const copied = ref(false);

const editingFor = ref<string | null>(null);
const editedRoles = ref<string[]>([]);

const assignableRoles = computed(() => roles.value.filter((r) => r.assignable));

async function load(): Promise<void> {
    await loader.run(async () => {
        const [m, r, i] = await Promise.all([
            apiFetch<{ data: Member[] }>(`${base.value}/members`),
            apiFetch<{ data: Role[] }>(`${base.value}/roles`),
            apiFetch<{ data: PendingInvitation[] }>(`${base.value}/invitations`),
        ]);
        members.value = m.data;
        roles.value = r.data;
        pending.value = i.data;
        if (!invite.value.role_id)
            invite.value.role_id = assignableRoles.value.find((x) => x.key === 'waiter')?.id ?? '';
    });
}

onMounted(load);

async function sendInvitation(): Promise<void> {
    copied.value = false;
    const result = await inviting.run(() =>
        apiFetch<{ data: CreatedInvitation }>(`${base.value}/invitations`, {
            method: 'POST',
            body: { ...invite.value },
        }),
    );
    if (result) {
        lastInvitation.value = result.data;
        invite.value.identifier = '';
        await load();
    }
}

async function copyLink(): Promise<void> {
    if (!lastInvitation.value) return;
    await navigator.clipboard?.writeText(lastInvitation.value.invitation_url).catch(() => undefined);
    copied.value = true;
}

async function revoke(id: string): Promise<void> {
    await acting.run(() => apiFetch(`${base.value}/invitations/${id}`, { method: 'DELETE' }));
    if (!acting.message.value) await load();
}

function startEditRoles(member: Member): void {
    editingFor.value = member.user_id;
    editedRoles.value = member.roles.filter((r) => r.scope === 'establishment').map((r) => r.id);
}

async function saveRoles(member: Member): Promise<void> {
    await acting.run(() =>
        apiFetch(`${base.value}/members/${member.user_id}/roles`, {
            method: 'PUT',
            body: { role_ids: editedRoles.value },
        }),
    );
    if (!acting.message.value) {
        editingFor.value = null;
        await load();
    }
}

async function setStatus(member: Member, status: 'active' | 'disabled'): Promise<void> {
    if (status === 'disabled' && !window.confirm(t('pro.team.confirmDisable', { name: member.name }))) return;
    await acting.run(() =>
        apiFetch(`${base.value}/members/${member.user_id}/status`, { method: 'PUT', body: { status } }),
    );
    if (!acting.message.value) await load();
}
</script>

<template>
    <div class="space-y-6">
        <p v-if="loader.message.value" class="alert-error" role="alert">{{ loader.message.value }}</p>
        <p v-if="acting.message.value" class="alert-error" role="alert">{{ acting.message.value }}</p>

        <section v-if="can('team.invite')" class="card">
            <h2 class="mb-4 text-lg font-semibold">{{ t('pro.team.inviteTitle') }}</h2>
            <form
                class="grid gap-4 sm:grid-cols-[1fr_14rem_auto] sm:items-start"
                novalidate
                @submit.prevent="sendInvitation"
            >
                <FormField
                    v-slot="f"
                    :label="t('pro.auth.identifier')"
                    :error="inviting.errorFor('identifier')"
                    :hint="t('pro.auth.identifierHint')"
                >
                    <input
                        :id="f.id"
                        v-model="invite.identifier"
                        class="input"
                        required
                        :aria-invalid="f.invalid"
                        :aria-describedby="f.describedBy"
                    />
                </FormField>
                <FormField v-slot="f" :label="t('pro.team.role')" :error="inviting.errorFor('role_id')">
                    <select :id="f.id" v-model="invite.role_id" class="input" :aria-invalid="f.invalid">
                        <option v-for="r in assignableRoles" :key="r.id" :value="r.id">{{ r.name }}</option>
                    </select>
                </FormField>
                <button type="submit" class="btn-primary sm:mt-6" :disabled="inviting.busy.value">
                    {{ t('pro.team.invite') }}
                </button>
            </form>
            <p v-if="inviting.message.value" class="alert-error mt-4" role="alert">{{ inviting.message.value }}</p>

            <div
                v-if="lastInvitation"
                class="alert-success mt-4 space-y-2"
                role="status"
                data-testid="invitation-result"
            >
                <p>{{ lastInvitation.delivery === 'email' ? t('pro.team.sentByEmail') : t('pro.team.sentManual') }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <code
                        class="rounded bg-white px-2 py-1 text-xs break-all ring-1 ring-emerald-200"
                        data-testid="invitation-url"
                        >{{ lastInvitation.invitation_url }}</code
                    >
                    <button type="button" class="btn-secondary" @click="copyLink">
                        {{ copied ? t('common.copied') : t('common.copy') }}
                    </button>
                </div>
            </div>
        </section>

        <section class="card">
            <h2 class="mb-4 text-lg font-semibold">{{ t('pro.team.title') }}</h2>
            <p v-if="loader.busy.value && members.length === 0">{{ t('common.loading') }}</p>
            <ul class="divide-y divide-stone-200" data-testid="members">
                <li v-for="m in members" :key="m.user_id" class="flex flex-wrap items-start justify-between gap-3 py-3">
                    <div>
                        <p class="font-medium">
                            {{ m.name }}
                            <span v-if="m.user_id === auth.user?.id" class="text-sm font-normal text-stone-500"
                                >({{ t('pro.team.you') }})</span
                            >
                        </p>
                        <p class="text-sm text-stone-600">{{ m.email ?? m.phone }}</p>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <span v-if="m.is_owner" class="badge bg-teal-100 text-teal-900">{{
                                t('pro.team.owner')
                            }}</span>
                            <span
                                v-for="r in m.roles.filter((x) => x.scope === 'establishment')"
                                :key="r.id"
                                class="badge"
                                >{{ r.name }}</span
                            >
                            <span v-if="m.status === 'disabled'" class="badge bg-red-100 text-red-800">{{
                                t('pro.team.disabled')
                            }}</span>
                        </div>

                        <form v-if="editingFor === m.user_id" class="mt-3 space-y-2" @submit.prevent="saveRoles(m)">
                            <fieldset class="grid gap-1 sm:grid-cols-2">
                                <legend class="label">{{ t('pro.team.editRoles') }}</legend>
                                <label
                                    v-for="r in assignableRoles"
                                    :key="r.id"
                                    class="flex min-h-11 items-center gap-2 text-sm"
                                >
                                    <input v-model="editedRoles" type="checkbox" :value="r.id" class="size-5" />
                                    {{ r.name }}
                                </label>
                            </fieldset>
                            <div class="flex gap-2">
                                <button
                                    type="submit"
                                    class="btn-primary"
                                    :disabled="acting.busy.value || editedRoles.length === 0"
                                >
                                    {{ t('common.save') }}
                                </button>
                                <button type="button" class="btn-secondary" @click="editingFor = null">
                                    {{ t('common.cancel') }}
                                </button>
                            </div>
                        </form>
                    </div>

                    <div
                        v-if="
                            can('team.manage') && !m.is_owner && m.user_id !== auth.user?.id && editingFor !== m.user_id
                        "
                        class="flex flex-wrap gap-2"
                    >
                        <button type="button" class="btn-secondary" @click="startEditRoles(m)">
                            {{ t('pro.team.editRoles') }}
                        </button>
                        <button
                            v-if="m.status === 'active'"
                            type="button"
                            class="btn-danger"
                            @click="setStatus(m, 'disabled')"
                        >
                            {{ t('pro.team.disable') }}
                        </button>
                        <button v-else type="button" class="btn-secondary" @click="setStatus(m, 'active')">
                            {{ t('pro.team.enable') }}
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <section class="card">
            <h2 class="mb-4 text-lg font-semibold">{{ t('pro.team.pendingTitle') }}</h2>
            <p v-if="pending.length === 0" class="text-stone-600">{{ t('pro.team.noPending') }}</p>
            <ul class="divide-y divide-stone-200" data-testid="pending-invitations">
                <li v-for="i in pending" :key="i.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="font-medium">{{ i.email ?? i.phone }}</p>
                        <p class="text-sm text-stone-600">
                            {{ i.role.name }} ·
                            {{ t('pro.team.expires', { date: d(new Date(i.expires_at), 'short') }) }}
                        </p>
                    </div>
                    <button v-if="can('team.invite')" type="button" class="btn-danger" @click="revoke(i.id)">
                        {{ t('pro.team.revoke') }}
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
