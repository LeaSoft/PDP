import { fetchJson } from '@/lib/csrf';
import { ref } from 'vue';

const pendingApprovalsCount = ref(0);
const isLoading = ref(false);

export function usePendingApprovalsCount() {
    async function loadPendingApprovalsCount() {
        try {
            isLoading.value = true;
            const response = await fetchJson(
                '/curator/mentees/pending-approvals/count.json',
            );
            pendingApprovalsCount.value = response?.total || 0;
        } catch (error) {
            // Keep the last known count: a network hiccup must not hide waiting entries
            console.error('Failed to load pending approvals count:', error);
        } finally {
            isLoading.value = false;
        }
    }

    async function refreshPendingApprovalsCount() {
        await loadPendingApprovalsCount();
    }

    return {
        pendingApprovalsCount,
        isLoading,
        loadPendingApprovalsCount,
        refreshPendingApprovalsCount,
    };
}
