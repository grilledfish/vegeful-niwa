import { readonly, ref } from 'vue';
import { ApiError, apiClient, initializeCsrf } from '../services/api/client';

const user = ref(null);
const initialized = ref(false);
const loading = ref(false);

export function useAuth() {
    async function fetchUser() {
        loading.value = true;
        try {
            const response = await apiClient.get('/api/me');
            user.value = response.data;
        } catch (error) {
            if (error instanceof ApiError && error.status === 401) user.value = null;
            else throw error;
        } finally {
            initialized.value = true;
            loading.value = false;
        }
    }

    async function login(credentials) {
        loading.value = true;
        try {
            await initializeCsrf();
            const response = await apiClient.post('/api/login', credentials);
            user.value = response.data;
            initialized.value = true;
        } finally {
            loading.value = false;
        }
    }

    async function logout() {
        loading.value = true;
        try {
            await apiClient.post('/api/logout');
            user.value = null;
        } finally {
            loading.value = false;
        }
    }

    return {
        user: readonly(user),
        initialized: readonly(initialized),
        loading: readonly(loading),
        fetchUser,
        login,
        logout,
    };
}
