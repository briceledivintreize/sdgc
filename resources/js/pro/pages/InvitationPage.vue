<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { apiFetch } from '@shared/api';
import FormField from '../components/FormField.vue';
import { useSubmit } from '../composables/useSubmit';
import { useAuthStore } from '../stores/auth';
import type { PublicInvitation, User } from '../types';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const loader = useSubmit();
const action = useSubmit();

const token = String(route.params.token);
const invitation = ref<PublicInvitation | null>(null);
const form = reactive({ name: '', password: '', password_confirmation: '' });

const target = computed(() => invitation.value?.email ?? invitation.value?.phone ?? '');
const matchesCurrentUser = computed(
    () =>
        !!auth.user &&
        !!invitation.value &&
        ((invitation.value.email !== null && auth.user.email === invitation.value.email) ||
            (invitation.value.phone !== null && auth.user.phone === invitation.value.phone)),
);

onMounted(async () => {
    invitation.value =
        (
            await loader.run(() =>
                apiFetch<{ data: PublicInvitation }>(`/public/invitations/${encodeURIComponent(token)}`),
            )
        )?.data ?? null;
});

async function goToEstablishment(establishmentId?: string): Promise<void> {
    await router.replace(establishmentId ? `/etablissements/${establishmentId}` : '/');
}

async function accept(): Promise<void> {
    const result = await action.run(() =>
        apiFetch<{ data: { establishment_id: string } }>(`/invitations/${encodeURIComponent(token)}/accept`, {
            method: 'POST',
        }),
    );
    if (result) await goToEstablishment(result.data.establishment_id);
}

async function register(): Promise<void> {
    const result = await action.run(() =>
        apiFetch<{ data: User }>(`/public/invitations/${encodeURIComponent(token)}/register`, {
            method: 'POST',
            body: { ...form },
        }),
    );
    if (result) {
        auth.setUser(result.data);
        await goToEstablishment();
    }
}
</script>

<template>
    <section class="card mx-auto max-w-lg">
        <h1 class="mb-4 text-2xl font-semibold">{{ t('pro.invitation.title') }}</h1>

        <p v-if="loader.busy.value">{{ t('common.loading') }}</p>
        <p v-else-if="loader.message.value" class="alert-error" role="alert">{{ loader.message.value }}</p>

        <template v-else-if="invitation">
            <p v-if="invitation.status !== 'pending'" class="alert-error" role="alert" data-testid="invitation-status">
                {{ t(`pro.invitation.status.${invitation.status}`) }}
            </p>

            <template v-else>
                <p class="text-stone-800">
                    {{
                        t('pro.invitation.intro', {
                            establishment: invitation.establishment_name,
                            role: invitation.role_name,
                        })
                    }}
                </p>
                <p class="mt-1 text-sm text-stone-600">{{ t('pro.invitation.for', { target }) }}</p>
                <p v-if="action.message.value" class="alert-error mt-4" role="alert">{{ action.message.value }}</p>

                <div v-if="auth.user" class="mt-5">
                    <button
                        v-if="matchesCurrentUser"
                        type="button"
                        class="btn-primary w-full"
                        :disabled="action.busy.value"
                        @click="accept"
                    >
                        {{ t('pro.invitation.accept') }}
                    </button>
                    <p v-else class="alert-error" role="alert">{{ t('pro.invitation.mismatch') }}</p>
                </div>

                <div v-else-if="invitation.account_exists" class="mt-5 space-y-3">
                    <p>{{ t('pro.invitation.loginFirst') }}</p>
                    <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" class="btn-primary w-full">
                        {{ t('pro.auth.login') }}
                    </RouterLink>
                </div>

                <form v-else class="mt-5 space-y-4" novalidate @submit.prevent="register">
                    <p>{{ t('pro.invitation.createAccount') }}</p>
                    <FormField v-slot="f" :label="t('pro.auth.name')" :error="action.errorFor('name')">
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
                        :label="t('pro.auth.password')"
                        :error="action.errorFor('password')"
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
                    <button type="submit" class="btn-primary w-full" :disabled="action.busy.value">
                        {{ t('pro.invitation.accept') }}
                    </button>
                </form>
            </template>
        </template>
    </section>
</template>
