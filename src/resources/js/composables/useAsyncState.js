import { readonly, ref } from 'vue';

export function useAsyncState(action) {
    const data = ref(null);
    const error = ref(null);
    const loading = ref(false);

    async function execute(...args) {
        loading.value = true;
        error.value = null;
        try {
            data.value = await action(...args);
            return data.value;
        } catch (caughtError) {
            error.value = caughtError;
            throw caughtError;
        } finally {
            loading.value = false;
        }
    }

    return { data: readonly(data), error: readonly(error), loading: readonly(loading), execute };
}
