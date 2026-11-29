<script setup lang="ts">
import { Sparkles } from 'lucide-vue-next';

interface Props {
    class?: string;
}

defineProps<Props>();
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-lg bg-gradient-to-br from-violet-600 to-indigo-600 text-white shadow-sm"
    >
        <Sparkles class="size-4" />
    </div>
    <div class="ml-1.5 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate font-semibold leading-none tracking-tight">Pixelforge Studio</span>
        <span class="truncate text-[11px] text-muted-foreground">AI Image Workbench</span>
    </div>
</template>
