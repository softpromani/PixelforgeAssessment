<script setup lang="ts">
import GenerationCard from '@/components/GenerationCard.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useGenerationPolling } from '@/composables/useGenerationPolling';
import { estimateGenerationCost, toDisplayUsd, toExactUsd } from '@/composables/usePricingEstimator';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    BreadcrumbItem,
    GenerationItem,
    GenerationQuality,
    GenerationSize,
    PricingConfig,
    SharedData,
} from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    Check,
    CreditCard,
    ImagePlus,
    Info,
    Loader2,
    Plus,
    Sparkles,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    pricing: PricingConfig;
    recentGenerations: GenerationItem[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Studio', href: '/studio' }];

const page = usePage<SharedData>();
const wallet = computed(() => page.props.auth.wallet);

const form = useForm<{
    prompt: string;
    size: GenerationSize;
    quality: GenerationQuality;
    reference_images: string[];
}>({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [],
});

const sizes: { value: GenerationSize; label: string; aspect: string; boxClass: string }[] = [
    { value: '1024x1024', label: '1024 × 1024', aspect: 'Square 1:1', boxClass: 'size-5' },
    { value: '1536x1024', label: '1536 × 1024', aspect: 'Landscape 3:2', boxClass: 'h-4 w-6' },
    { value: '1024x1536', label: '1024 × 1536', aspect: 'Portrait 2:3', boxClass: 'h-6 w-4' },
];

const qualities: { value: GenerationQuality; label: string; hint: string }[] = [
    { value: 'low', label: 'Low', hint: 'Fast draft' },
    { value: 'medium', label: 'Medium', hint: 'Balanced' },
    { value: 'high', label: 'High', hint: 'Max detail' },
];

const testKeywords = ['[succeed]', '[slow]', '[fail]', '[duplicate]', '[blocked]', '[overloaded]'];

const validRefCount = computed(() => form.reference_images.filter((url) => url.trim().length > 0).length);

const estimate = computed(() =>
    estimateGenerationCost(
        form.prompt,
        form.size,
        form.quality,
        validRefCount.value,
        props.pricing,
        25,
    ),
);

const canAfford = computed(() => {
    if (!wallet.value) return false;
    return wallet.value.available_nanodollars >= estimate.value.userMaxNano;
});

const canSubmit = computed(() => {
    return !form.processing && form.prompt.trim().length > 0 && canAfford.value;
});

const recentList = ref<GenerationItem[]>([...props.recentGenerations]);
watch(
    () => props.recentGenerations,
    (next) => {
        recentList.value = [...next];
    },
);

const { hasActive } = useGenerationPolling(recentList, 3000);

const addReferenceImage = () => {
    if (form.reference_images.length < 4) {
        form.reference_images.push('');
    }
};

const removeReferenceImage = (index: number) => {
    form.reference_images.splice(index, 1);
};

const appendKeyword = (kw: string) => {
    const trimmed = form.prompt.trim();
    if (!trimmed.toLowerCase().includes(kw.toLowerCase())) {
        form.prompt = trimmed ? `${trimmed} ${kw}` : `A serene geometric composition ${kw}`;
    }
};

const quickTopUpBusy = ref(false);
const quickBuyTen = () => {
    quickTopUpBusy.value = true;
    router.post(
        route('credits.store'),
        { amount_usd: 10 },
        {
            preserveScroll: true,
            onFinish: () => {
                quickTopUpBusy.value = false;
            },
        },
    );
};

const submit = () => {
    form.post(route('generations.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.clearErrors();
        },
    });
};
</script>

<template>
    <Head title="Studio" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-8 p-4 md:p-6">
            <!-- Header -->
            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Image Generation Studio</h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Powered by Pixelforge. Live upfront cost estimates include our 25% studio markup — failed generations cost $0.00.
                    </p>
                </div>
                <div v-if="hasActive" class="inline-flex items-center gap-2 rounded-full border bg-card px-3 py-1 text-xs text-muted-foreground">
                    <Loader2 class="size-3.5 animate-spin text-primary" />
                    Syncing active generations…
                </div>
            </div>

            <!-- Composer + Estimator Grid -->
            <form class="grid gap-6 lg:grid-cols-12" @submit.prevent="submit">
                <!-- Left Controls -->
                <div class="space-y-6 rounded-xl border border-border bg-card p-5 shadow-sm lg:col-span-7">
                    <!-- Prompt -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <Label for="prompt" class="text-sm font-medium">Prompt</Label>
                            <span class="font-mono text-xs text-muted-foreground">
                                {{ estimate.characters.toLocaleString() }} / 4,000 chars (~{{ estimate.inputTextEstimated }} text tokens)
                            </span>
                        </div>
                        <textarea
                            id="prompt"
                            v-model="form.prompt"
                            rows="4"
                            maxlength="4000"
                            required
                            placeholder="Describe the image you want to create (e.g., A lighthouse on a misty cliff at dawn, oil painting)…"
                            class="flex min-h-[116px] w-full rounded-lg border border-input bg-background px-3.5 py-2.5 text-sm shadow-xs transition placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        />
                        <InputError :message="form.errors.prompt" />

                        <!-- Pixelforge Test Keyword Pills -->
                        <div class="flex flex-wrap items-center gap-1.5 pt-1">
                            <span class="text-[11px] text-muted-foreground">Test keywords:</span>
                            <button
                                v-for="kw in testKeywords"
                                :key="kw"
                                type="button"
                                class="rounded-md border border-border bg-muted/40 px-2 py-0.5 font-mono text-[11px] text-muted-foreground transition hover:border-primary/40 hover:text-foreground"
                                @click="appendKeyword(kw)"
                            >
                                {{ kw }}
                            </button>
                        </div>
                    </div>

                    <!-- Size -->
                    <div class="space-y-2">
                        <Label class="text-sm font-medium">Dimensions</Label>
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            <button
                                v-for="option in sizes"
                                :key="option.value"
                                type="button"
                                class="flex items-center gap-3 rounded-lg border p-3 text-left transition"
                                :class="
                                    form.size === option.value
                                        ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                        : 'border-border hover:border-foreground/30'
                                "
                                @click="form.size = option.value"
                            >
                                <div class="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted">
                                    <span class="rounded-[2px] border-2 border-current" :class="option.boxClass" />
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold">{{ option.label }}</div>
                                    <div class="text-[11px] text-muted-foreground">{{ option.aspect }}</div>
                                </div>
                            </button>
                        </div>
                        <InputError :message="form.errors.size" />
                    </div>

                    <!-- Quality -->
                    <div class="space-y-2">
                        <Label class="text-sm font-medium">Quality</Label>
                        <div class="grid grid-cols-3 gap-2.5">
                            <button
                                v-for="q in qualities"
                                :key="q.value"
                                type="button"
                                class="flex flex-col rounded-lg border p-3 text-left transition"
                                :class="
                                    form.quality === q.value
                                        ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                        : 'border-border hover:border-foreground/30'
                                "
                                @click="form.quality = q.value"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-semibold">{{ q.label }}</span>
                                    <Check v-if="form.quality === q.value" class="size-3.5 text-primary" />
                                </div>
                                <span class="mt-0.5 text-[11px] text-muted-foreground">{{ q.hint }}</span>
                            </button>
                        </div>
                        <InputError :message="form.errors.quality" />
                    </div>

                    <!-- Reference Images -->
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between">
                            <div>
                                <Label class="text-sm font-medium">Reference Image URLs (Optional)</Label>
                                <p class="text-[11px] text-muted-foreground">
                                    Up to 4 public http(s) URLs. Each adds {{ pricing.tokens.per_reference_image }} input image tokens.
                                </p>
                            </div>
                            <Button
                                v-if="form.reference_images.length < 4"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="addReferenceImage"
                            >
                                <ImagePlus class="mr-1.5 size-3.5" />
                                Add URL
                            </Button>
                        </div>

                        <div v-if="form.reference_images.length > 0" class="space-y-2">
                            <div v-for="(_, index) in form.reference_images" :key="index" class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <Input
                                        v-model="form.reference_images[index]"
                                        type="url"
                                        placeholder="https://example.com/reference-style.png"
                                        class="flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="shrink-0 text-muted-foreground hover:text-destructive"
                                        aria-label="Remove reference image"
                                        @click="removeReferenceImage(index)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                                <InputError :message="(form.errors as Record<string, string>)[`reference_images.${index}`]" />
                            </div>
                        </div>
                        <InputError :message="form.errors.reference_images" />
                    </div>
                </div>

                <!-- Right Cost & Wallet Panel -->
                <div class="space-y-4 lg:col-span-5">
                    <div class="sticky top-6 rounded-xl border border-border bg-card p-5 shadow-sm">
                        <div class="flex items-center justify-between border-b border-border pb-4">
                            <div>
                                <span class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Estimated Price</span>
                                <div
                                    class="mt-1 font-mono text-3xl font-bold tracking-tight"
                                    :title="`Exact estimate: $${toExactUsd(estimate.userEstimatedNano)}`"
                                >
                                    {{ toDisplayUsd(estimate.userEstimatedNano, 4) }}
                                </div>
                                <p class="mt-0.5 font-mono text-xs text-muted-foreground">
                                    Range: {{ toDisplayUsd(estimate.userMinNano, 4) }} – {{ toDisplayUsd(estimate.userMaxNano, 4) }}
                                </p>
                            </div>
                            <span class="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                                +{{ estimate.markupPercent }}% markup
                            </span>
                        </div>

                        <!-- Token & Cost Breakdown -->
                        <div class="mt-4 space-y-2.5 text-xs">
                            <div class="flex items-center justify-between text-muted-foreground">
                                <span>
                                    Input text (~{{ estimate.inputTextMin }}–{{ estimate.inputTextMax }} tokens @ ${{ pricing.rates.input_text_tokens }}/1M)
                                </span>
                                <span class="font-mono">
                                    {{ toDisplayUsd(estimate.inputTextEstimated * Number(pricing.rates.input_text_tokens) * 1000, 6) }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between text-muted-foreground">
                                <span>
                                    Input images ({{ estimate.inputImage }} tokens @ ${{ pricing.rates.input_image_tokens }}/1M)
                                </span>
                                <span class="font-mono">
                                    {{ toDisplayUsd(estimate.inputImage * Number(pricing.rates.input_image_tokens) * 1000, 6) }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between text-muted-foreground">
                                <span>
                                    Output ({{ estimate.output.toLocaleString() }} exact @ ${{ pricing.rates.output_tokens }}/1M)
                                </span>
                                <span class="font-mono">
                                    {{ toDisplayUsd(estimate.output * Number(pricing.rates.output_tokens) * 1000, 6) }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between text-muted-foreground">
                                <span>
                                    Reasoning ({{ estimate.reasoningMin.toLocaleString() }}–{{ estimate.reasoningMax.toLocaleString() }} @ ${{ pricing.rates.reasoning_tokens }}/1M)
                                </span>
                                <span class="font-mono">
                                    {{ toDisplayUsd(estimate.reasoningEstimated * Number(pricing.rates.reasoning_tokens) * 1000, 6) }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between border-t border-border/60 pt-2.5 font-medium">
                                <span>Provider Cost (est.)</span>
                                <span class="font-mono">{{ toDisplayUsd(estimate.providerEstimatedNano, 4) }}</span>
                            </div>
                            <div class="flex items-center justify-between font-medium">
                                <span>Studio Fee (+{{ estimate.markupPercent }}%)</span>
                                <span class="font-mono">
                                    {{ toDisplayUsd(estimate.userEstimatedNano - estimate.providerEstimatedNano, 4) }}
                                </span>
                            </div>
                        </div>

                        <!-- Wallet Affordability Check -->
                        <div class="mt-5 rounded-lg border border-border/80 bg-muted/30 p-3.5 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="text-muted-foreground">Available Balance</span>
                                <span class="font-mono font-semibold">{{ wallet?.available_display ?? '$0.00' }}</span>
                            </div>
                            <div class="mt-1 flex items-center justify-between">
                                <span class="text-muted-foreground">Max Hold on Submit</span>
                                <span class="font-mono font-medium">{{ toDisplayUsd(estimate.userMaxNano, 4) }}</span>
                            </div>
                            <p class="mt-2 flex items-start gap-1.5 text-[11px] text-muted-foreground">
                                <Info class="mt-0.5 size-3.5 shrink-0" />
                                <span>
                                    We hold the worst-case amount while processing, settle only the exact final token cost, and refund 100% if it fails.
                                </span>
                            </p>
                        </div>

                        <!-- Insufficient Credits Block -->
                        <div
                            v-if="!canAfford"
                            class="mt-4 rounded-lg border border-amber-500/40 bg-amber-500/10 p-3.5 text-xs text-amber-800 dark:text-amber-200"
                        >
                            <div class="flex items-start gap-2">
                                <AlertTriangle class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                                <div class="space-y-2">
                                    <p class="font-medium">
                                        Insufficient credits for worst-case cost ({{ toDisplayUsd(estimate.userMaxNano, 4) }}).
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            :disabled="quickTopUpBusy"
                                            @click="quickBuyTen"
                                        >
                                            <Plus class="mr-1 size-3.5" />
                                            {{ quickTopUpBusy ? 'Adding…' : 'Buy $10 credits' }}
                                        </Button>
                                        <Button type="button" size="sm" variant="outline" as-child>
                                            <Link :href="route('credits')">
                                                <CreditCard class="mr-1 size-3.5" />
                                                Custom amount
                                            </Link>
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <InputError class="mt-3" :message="(form.errors as Record<string, string>).credits" />

                        <Button type="submit" size="lg" class="mt-5 w-full" :disabled="!canSubmit">
                            <Loader2 v-if="form.processing" class="mr-2 size-4 animate-spin" />
                            <Sparkles v-else class="mr-2 size-4" />
                            {{ form.processing ? 'Submitting to Pixelforge…' : 'Generate Image' }}
                        </Button>
                    </div>
                </div>
            </form>

            <!-- Recent Generations -->
            <section class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-semibold tracking-tight">Recent Generations</h2>
                        <p class="text-xs text-muted-foreground">Updates live via webhooks and background status sync.</p>
                    </div>
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="route('history')">
                            View full history
                            <ArrowRight class="ml-1.5 size-3.5" />
                        </Link>
                    </Button>
                </div>

                <div v-if="recentList.length > 0" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <GenerationCard v-for="gen in recentList" :key="gen.id" :generation="gen" />
                </div>

                <div
                    v-else
                    class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card/50 p-12 text-center"
                >
                    <Sparkles class="size-8 text-muted-foreground/60" />
                    <h3 class="mt-3 text-sm font-medium">No generations yet</h3>
                    <p class="mt-1 max-w-sm text-xs text-muted-foreground">
                        Write a prompt above, review the upfront token estimate, and generate your first Pixelforge image.
                    </p>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
