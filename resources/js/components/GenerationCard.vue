<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import type { GenerationItem } from '@/types';
import { AlertCircle, Clock, ImageOff, Loader2, Sparkles } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{
    generation: GenerationItem;
}>();

const imageLoadFailed = ref(false);

const formatDate = (iso: string | null) => {
    if (!iso) return '—';
    return new Date(iso).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <article
        class="group flex flex-col overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm transition-all hover:shadow-md"
    >
        <!-- Visual Canvas -->
        <div class="relative aspect-[4/3] w-full overflow-hidden bg-muted/40">
            <template v-if="generation.status === 'succeeded'">
                <a
                    v-if="generation.image_url && !generation.image_expired && !imageLoadFailed"
                    :href="generation.image_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    title="Open full-size image"
                    class="block h-full w-full"
                >
                    <img
                        :src="generation.image_url"
                        :alt="generation.prompt"
                        loading="lazy"
                        class="h-full w-full object-contain transition-transform duration-300 group-hover:scale-[1.02]"
                        @error="imageLoadFailed = true"
                    />
                </a>
                <div v-else class="flex h-full w-full flex-col items-center justify-center gap-2 p-6 text-center text-muted-foreground">
                    <ImageOff class="size-8 opacity-60" />
                    <p class="text-xs font-medium">Image URL expired</p>
                    <p class="text-[11px] opacity-75">Pixelforge signed URLs expire after 24 hours.</p>
                </div>
            </template>

            <template v-else-if="generation.status === 'failed'">
                <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-rose-500/5 p-5 text-center">
                    <AlertCircle class="size-8 text-rose-500" />
                    <p class="text-xs font-semibold text-rose-600 dark:text-rose-400">
                        {{ generation.error_code ?? 'generation_failed' }}
                    </p>
                    <p class="line-clamp-3 text-xs text-muted-foreground">
                        {{ generation.error_message ?? 'Generation failed. You were not charged.' }}
                    </p>
                </div>
            </template>

            <template v-else>
                <div class="flex h-full w-full flex-col items-center justify-center gap-3 p-6 text-center">
                    <div class="relative flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary">
                        <Loader2 v-if="generation.status === 'processing'" class="size-6 animate-spin" />
                        <Clock v-else class="size-6 animate-pulse" />
                    </div>
                    <div>
                        <p class="text-sm font-medium">
                            {{ generation.status === 'processing' ? 'Rendering artwork…' : 'Waiting in queue…' }}
                        </p>
                        <p class="mt-0.5 text-xs text-muted-foreground">Up to {{ generation.max_user_cost_display }} held until completion</p>
                    </div>
                </div>
            </template>

            <div class="absolute left-3 top-3 rounded-full bg-background/90 backdrop-blur-sm">
                <StatusBadge :status="generation.status" />
            </div>

            <div class="absolute right-3 top-3 flex items-center gap-1.5">
                <span class="rounded-md bg-background/85 px-2 py-0.5 text-[11px] font-medium backdrop-blur-sm">
                    {{ generation.size }}
                </span>
                <span class="rounded-md bg-background/85 px-2 py-0.5 text-[11px] font-medium capitalize backdrop-blur-sm">
                    {{ generation.quality }}
                </span>
            </div>
        </div>

        <!-- Details & Billing -->
        <div class="flex flex-1 flex-col justify-between gap-3 p-4">
            <div class="space-y-1.5">
                <p class="line-clamp-2 text-sm font-medium leading-snug" :title="generation.prompt">
                    {{ generation.prompt }}
                </p>
                <div class="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                    <span>{{ formatDate(generation.created_at) }}</span>
                    <span v-if="generation.reference_images.length > 0">
                        • {{ generation.reference_images.length }} ref image{{ generation.reference_images.length > 1 ? 's' : '' }}
                    </span>
                    <span v-if="generation.pixelforge_id" class="font-mono opacity-75"> • {{ generation.pixelforge_id }} </span>
                </div>
            </div>

            <!-- Cost Comparison Box -->
            <div class="rounded-lg border border-border/70 bg-muted/30 p-3 text-xs">
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <span class="block text-[11px] text-muted-foreground">Estimated</span>
                        <span
                            class="font-mono font-medium"
                            :title="`Exact: $${generation.estimated_user_cost_usd} (range ${generation.min_user_cost_display} – ${generation.max_user_cost_display})`"
                        >
                            {{ generation.estimated_user_cost_display }}
                        </span>
                    </div>

                    <div class="text-right">
                        <span class="block text-[11px] text-muted-foreground">Actual Charged</span>
                        <span
                            v-if="generation.status === 'succeeded' && generation.actual_user_cost_display"
                            class="font-mono font-semibold text-emerald-600 dark:text-emerald-400"
                            :title="`Exact user charge: $${generation.actual_user_cost_usd} | Provider: $${generation.actual_provider_cost_usd}`"
                        >
                            {{ generation.actual_user_cost_display }}
                        </span>
                        <span v-else-if="generation.status === 'failed'" class="font-mono font-semibold text-muted-foreground"> $0.00 (Free) </span>
                        <span v-else class="font-mono text-muted-foreground">Pending</span>
                    </div>
                </div>

                <div
                    v-if="generation.usage"
                    class="mt-2.5 flex flex-wrap items-center justify-between gap-1 border-t border-border/60 pt-2 text-[11px] text-muted-foreground"
                >
                    <span class="inline-flex items-center gap-1">
                        <Sparkles class="size-3" />
                        {{ generation.usage.total_tokens.toLocaleString() }} tokens
                    </span>
                    <span class="font-mono">
                        txt {{ generation.usage.input_text_tokens }} · img {{ generation.usage.input_image_tokens }} · out
                        {{ generation.usage.output_tokens }} · rsn {{ generation.usage.reasoning_tokens }}
                    </span>
                </div>
            </div>
        </div>
    </article>
</template>
