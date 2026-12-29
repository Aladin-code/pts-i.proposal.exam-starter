import { reactive } from 'vue';
import { api, ApiError, errorMessage, getToken, setToken } from './api';
import type { User } from './types';

export const auth = reactive({
    user: null as User | null,
    ready: false,
    error: '',
});

let initialization: Promise<void> | null = null;

export function initializeAuth(): Promise<void> {
    if (initialization) return initialization;
    initialization = (async () => {
        try {
            if (getToken()) auth.user = await api.me();
        } catch (error) {
            if (error instanceof ApiError && error.status === 401)
                setToken(null);
            else auth.error = errorMessage(error);
        } finally {
            auth.ready = true;
        }
    })();
    return initialization;
}

export async function signIn(email: string, password: string): Promise<void> {
    const response = await api.login(email, password);
    setToken(response.token);
    auth.user = response.user;
    auth.error = '';
}

export async function signOut(): Promise<void> {
    await api.logout();
    setToken(null);
    auth.user = null;
    auth.error = '';
}

window.addEventListener('session-expired', () => {
    auth.user = null;
    auth.error = 'Your session has expired. Please sign in again.';
});
