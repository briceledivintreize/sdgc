import { defineStore } from 'pinia';
import { ref } from 'vue';
import { ApiError, apiFetch } from '@shared/api';
import type { User } from '../types';

/** Session du personnel (cookie httpOnly Sanctum : aucun jeton n'est stocké côté navigateur). */
export const useAuthStore = defineStore('auth', () => {
    const user = ref<User | null>(null);
    const loaded = ref(false);

    async function fetchMe(): Promise<User | null> {
        try {
            user.value = (await apiFetch<{ data: User }>('/auth/me')).data;
        } catch (error) {
            if (!(error instanceof ApiError && error.status === 401)) throw error;
            user.value = null;
        } finally {
            loaded.value = true;
        }
        return user.value;
    }

    async function login(identifier: string, password: string): Promise<void> {
        user.value = (
            await apiFetch<{ data: User }>('/auth/login', { method: 'POST', body: { identifier, password } })
        ).data;
    }

    async function register(payload: {
        name: string;
        identifier: string;
        password: string;
        password_confirmation: string;
    }): Promise<void> {
        user.value = (await apiFetch<{ data: User }>('/auth/register', { method: 'POST', body: payload })).data;
    }

    function setUser(value: User): void {
        user.value = value;
        loaded.value = true;
    }

    async function logout(): Promise<void> {
        await apiFetch('/auth/logout', { method: 'POST' });
        user.value = null;
    }

    return { user, loaded, fetchMe, login, register, setUser, logout };
});
