<script setup lang="ts">
import type { GenerationStatus } from '@/types';
import { computed } from 'vue';

const props = defineProps<{
    status: GenerationStatus;
}>();

const STATUS_MAP: Record<GenerationStatus, { label: string; classes: string; dot: string }> = {
    queued: {
        label: 'Queued',
        classes: 'bg-amber-500/12 text-amber-700 border-amber-500/30 dark:text-amber-300',
        dot: 'bg-amber-500 animate-pulse',
    },
    processing: {
        label: 'Processing',
        classes: 'bg-sky-500/12 text-sky-700 border-sky-500/30 dark:text-sky-300',
        dot: 'bg-sky-500 animate-ping',
    },
    succeeded: {
        label: 'Succeeded',
        classes: 'bg-emerald-500/12 text-emerald-700 border-emerald-500/30 dark:text-emerald-300',
        dot: 'bg-emerald-500',
    },
    failed: {
        label: 'Failed',
        classes: 'bg-rose-500/12 text-rose-700 border-rose-500/30 dark:text-rose-300',
        dot: 'bg-rose-500',
    },
};

const config = computed(() => STATUS_MAP[props.status] ?? STATUS_MAP.queued);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium capitalize"
        :class="config.classes"
    >
        <span class="relative flex size-2">
            <span class="inline-flex size-2 rounded-full" :class="config.dot" />
        </span>
        {{ config.label }}
    </span>
</template>
