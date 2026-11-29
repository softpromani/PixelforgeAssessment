<script setup lang="ts">
import GenerationCard from '@/components/GenerationCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useGenerationPolling } from '@/composables/useGenerationPolling';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, GenerationItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { History as HistoryIcon, Loader2, Search, Sparkles } from 'lucide-vue-next';
import { ref, watch } from 'vue';

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedGenerations {
    data: GenerationItem[];
    links: PaginationLink[];
    total: number;
}

const props = defineProps<{
    generations: PaginatedGenerations;
    filters: {
        status: string;
        search: string;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'History', href: '/history' }];

const items = ref<GenerationItem[]>([...props.generations.data]);
watch(
    () => props.generations.data,
    (next) => {
        items.value = [...next];
    },
);

const { hasActive } = useGenerationPolling(items, 3000);

const statusTabs = [
    { value: 'all', label: 'All' },
    { value: 'queued', label: 'Queued' },
    { value: 'processing', label: 'Processing' },
    { value: 'succeeded', label: 'Succeeded' },
    { value: 'failed', label: 'Failed' },
];

const search = ref(props.filters.search);

const applyFilter = (status: string) => {
    router.get(
        route('history'),
        { status, search: search.value || undefined },
        { preserveState: true, replace: true },
    );
};

const submitSearch = () => {
    applyFilter(props.filters.status);
};
</script>

<template>
    <Head title="History" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Generation History</h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ generations.total }} total request{{ generations.total === 1 ? '' : 's' }} — comparing upfront estimates with exact final token charges.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <div
                        v-if="hasActive"
                        class="inline-flex items-center gap-2 rounded-full border bg-card px-3 py-1 text-xs text-muted-foreground"
                    >
                        <Loader2 class="size-3.5 animate-spin text-primary" />
                        Live updates on
                    </div>
                    <Button as-child size="sm">
                        <Link :href="route('studio')">
                            <Sparkles class="mr-1.5 size-3.5" />
                            New generation
                        </Link>
                    </Button>
                </div>
            </div>

            <!-- Filters & Search -->
            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="tab in statusTabs"
                        :key="tab.value"
                        type="button"
                        class="rounded-lg border px-3 py-1.5 text-xs font-medium transition"
                        :class="
                            filters.status === tab.value
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-card text-muted-foreground hover:text-foreground'
                        "
                        @click="applyFilter(tab.value)"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <form class="flex w-full max-w-xs items-center gap-2" @submit.prevent="submitSearch">
                    <div class="relative flex-1">
                        <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                        <Input v-model="search" placeholder="Search prompts…" class="pl-8" />
                    </div>
                    <Button type="submit" variant="outline" size="sm">Filter</Button>
                </form>
            </div>

            <!-- Grid -->
            <div v-if="items.length > 0" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <GenerationCard v-for="gen in items" :key="gen.id" :generation="gen" />
            </div>

            <div
                v-else
                class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card/50 p-14 text-center"
            >
                <HistoryIcon class="size-8 text-muted-foreground/60" />
                <h3 class="mt-3 text-sm font-medium">No matching generations</h3>
                <p class="mt-1 text-xs text-muted-foreground">Try clearing your filters or create a new image in the Studio.</p>
            </div>

            <!-- Pagination -->
            <nav v-if="generations.links.length > 3" class="flex flex-wrap items-center justify-center gap-1.5 pt-2">
                <template v-for="(link, idx) in generations.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="rounded-md border px-3 py-1.5 text-xs font-medium transition"
                        :class="
                            link.active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-card hover:bg-muted'
                        "
                    >
                        <span v-html="link.label" />
                    </Link>
                    <span
                        v-else
                        class="rounded-md border border-border/50 px-3 py-1.5 text-xs text-muted-foreground opacity-50"
                        v-html="link.label"
                    />
                </template>
            </nav>
        </div>
    </AppLayout>
</template>
