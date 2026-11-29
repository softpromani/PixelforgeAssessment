import type { GenerationItem, SharedData, WalletSummary } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, watch, type Ref } from 'vue';

/**
 * Shared polling composable for live generation updates.
 * Automatically polls GET /generations/status while any generation is non-terminal,
 * and updates both the passed list and Inertia's shared wallet summary.
 */
export function useGenerationPolling(items: Ref<GenerationItem[]>, intervalMs = 3000) {
    const page = usePage<SharedData>();
    const hasActive = computed(() => items.value.some((g) => !g.is_terminal));

    let timer: ReturnType<typeof setInterval> | null = null;
    let inFlight = false;

    const pollOnce = async () => {
        if (inFlight || !hasActive.value) {
            return;
        }

        const activeIds = items.value
            .filter((g) => !g.is_terminal)
            .map((g) => g.id)
            .join(',');

        if (!activeIds) {
            return;
        }

        inFlight = true;
        try {
            const response = await fetch(`${route('generations.status')}?ids=${encodeURIComponent(activeIds)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            const data: { generations?: GenerationItem[]; wallet?: WalletSummary } = await response.json();

            if (Array.isArray(data.generations)) {
                const byId = new Map(data.generations.map((g) => [g.id, g]));
                items.value = items.value.map((existing) => byId.get(existing.id) ?? existing);
            }

            if (data.wallet && page.props.auth) {
                page.props.auth.wallet = data.wallet;
            }
        } catch {
            // Silently ignore transient network hiccups during polling.
        } finally {
            inFlight = false;
        }
    };

    const start = () => {
        if (timer !== null) return;
        timer = setInterval(pollOnce, intervalMs);
    };

    const stop = () => {
        if (timer === null) return;
        clearInterval(timer);
        timer = null;
    };

    watch(
        hasActive,
        (active) => {
            if (active) {
                start();
            } else {
                stop();
            }
        },
        { immediate: true },
    );

    onUnmounted(stop);

    return {
        hasActive,
        pollOnce,
    };
}
