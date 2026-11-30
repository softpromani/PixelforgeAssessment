<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, Coins, DollarSign, Image as ImageIcon, RefreshCw, TrendingUp } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface DailyRow {
    date: string;
    generations: number;
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
    provider_cost_usd: string;
    user_spend_usd: string;
    profit_usd: string;
    provider_cost_display: string;
    user_spend_display: string;
    profit_display: string;
    pixelforge_cost_usd: string | null;
    pixelforge_generations: number | null;
    reconciliation_diff_usd: string | null;
    reconciled: boolean;
}

interface UserRow {
    user_id: number;
    name: string;
    email: string;
    generations: number;
    provider_cost_usd: string;
    user_spend_usd: string;
    profit_usd: string;
    provider_cost_display: string;
    user_spend_display: string;
    profit_display: string;
    balance_display: string;
}

interface ReportPayload {
    start_date: string;
    end_date: string;
    summary: {
        generations: number;
        provider_cost_usd: string;
        user_spend_usd: string;
        profit_usd: string;
        provider_cost_display: string;
        user_spend_display: string;
        profit_display: string;
    };
    daily: DailyRow[];
    users: UserRow[];
    reconciliation: {
        status: 'ok' | 'unconfigured' | 'error';
        error: string | null;
        pixelforge_total_cost_usd: string | null;
        pixelforge_total_generations: number | null;
        diff_usd: string | null;
        is_exact_match: boolean;
    };
}

const props = defineProps<{
    report: ReportPayload;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Operator Report', href: '/admin/report' }];

const startDate = ref(props.report.start_date);
const endDate = ref(props.report.end_date);
const showEmptyDays = ref(false);

const hasDayActivity = (day: DailyRow): boolean => {
    return (
        day.generations > 0 ||
        (day.pixelforge_generations ?? 0) > 0 ||
        day.provider_cost_usd !== '0.000000000' ||
        (day.pixelforge_cost_usd !== null && day.pixelforge_cost_usd !== '0.000000000') ||
        (day.pixelforge_cost_usd !== null && !day.reconciled)
    );
};

const emptyDaysCount = computed(() => props.report.daily.filter((day) => !hasDayActivity(day)).length);
const visibleDailyRows = computed(() => (showEmptyDays.value ? props.report.daily : props.report.daily.filter(hasDayActivity)));

const applyRange = () => {
    router.get(route('admin.report'), { start_date: startDate.value, end_date: endDate.value }, { preserveState: false });
};

const selectLastDays = (days: number) => {
    const end = new Date();
    const start = new Date(end.getTime() - (days - 1) * 86400_000);
    startDate.value = start.toISOString().slice(0, 10);
    endDate.value = end.toISOString().slice(0, 10);
    applyRange();
};
</script>

<template>
    <Head title="Operator Report" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
            <!-- Header & UTC Date Filter -->
            <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Operator Revenue & Reconciliation Report</h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Grouped by UTC completion date to reconcile 1:1 with Pixelforge <code class="font-mono">GET /v1/usage</code>.
                    </p>
                </div>

                <form class="flex flex-wrap items-center gap-2" @submit.prevent="applyRange">
                    <div class="flex items-center gap-1">
                        <Button type="button" variant="outline" size="sm" @click="selectLastDays(7)">7d</Button>
                        <Button type="button" variant="outline" size="sm" @click="selectLastDays(14)">14d</Button>
                        <Button type="button" variant="outline" size="sm" @click="selectLastDays(30)">30d</Button>
                    </div>
                    <Input v-model="startDate" type="date" class="w-36" />
                    <span class="text-xs text-muted-foreground">to</span>
                    <Input v-model="endDate" type="date" class="w-36" />
                    <Button type="submit" size="sm">
                        <RefreshCw class="mr-1.5 size-3.5" />
                        Refresh
                    </Button>
                </form>
            </div>

            <!-- Reconciliation Banner -->
            <div
                class="flex flex-col justify-between gap-3 rounded-xl border p-4 sm:flex-row sm:items-center"
                :class="
                    report.reconciliation.status === 'ok'
                        ? report.reconciliation.is_exact_match
                            ? 'border-emerald-500/40 bg-emerald-500/10'
                            : 'border-amber-500/40 bg-amber-500/10'
                        : 'border-border bg-muted/40'
                "
            >
                <div class="flex items-start gap-3">
                    <CheckCircle2
                        v-if="report.reconciliation.status === 'ok' && report.reconciliation.is_exact_match"
                        class="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                    />
                    <AlertTriangle v-else class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400" />
                    <div>
                        <p class="text-sm font-semibold">
                            <template v-if="report.reconciliation.status === 'ok' && report.reconciliation.is_exact_match">
                                Exact Reconciliation Match with Pixelforge /v1/usage
                            </template>
                            <template v-else-if="report.reconciliation.status === 'ok'">
                                Provider Usage Variance Detected (Diff: ${{ report.reconciliation.diff_usd }})
                            </template>
                            <template v-else> Live Pixelforge /v1/usage Reconciliation Unavailable </template>
                        </p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            <template v-if="report.reconciliation.status === 'ok'">
                                Local Provider Cost: <strong class="font-mono">${{ report.summary.provider_cost_usd }}</strong> ({{
                                    report.summary.generations
                                }}
                                gens) · Pixelforge /v1/usage:
                                <strong class="font-mono">${{ report.reconciliation.pixelforge_total_cost_usd }}</strong>
                                ({{ report.reconciliation.pixelforge_total_generations }} gens)
                            </template>
                            <template v-else>
                                {{ report.reconciliation.error }}
                            </template>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Summary KPIs -->
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Succeeded Generations</span>
                        <ImageIcon class="size-4 text-primary" />
                    </div>
                    <div class="mt-2 font-mono text-2xl font-bold">{{ report.summary.generations.toLocaleString() }}</div>
                </div>

                <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-xs text-muted-foreground">
                        <span>User Credit Spend</span>
                        <Coins class="size-4 text-sky-500" />
                    </div>
                    <div class="mt-2 font-mono text-2xl font-bold" :title="`Exact: $${report.summary.user_spend_usd}`">
                        {{ report.summary.user_spend_display }}
                    </div>
                    <p class="mt-1 font-mono text-[11px] text-muted-foreground">${{ report.summary.user_spend_usd }}</p>
                </div>

                <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Pixelforge Provider Cost</span>
                        <DollarSign class="size-4 text-amber-500" />
                    </div>
                    <div class="mt-2 font-mono text-2xl font-bold" :title="`Exact: $${report.summary.provider_cost_usd}`">
                        {{ report.summary.provider_cost_display }}
                    </div>
                    <p class="mt-1 font-mono text-[11px] text-muted-foreground">${{ report.summary.provider_cost_usd }}</p>
                </div>

                <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Net Studio Profit (+25%)</span>
                        <TrendingUp class="size-4 text-emerald-500" />
                    </div>
                    <div
                        class="mt-2 font-mono text-2xl font-bold text-emerald-600 dark:text-emerald-400"
                        :title="`Exact: $${report.summary.profit_usd}`"
                    >
                        {{ report.summary.profit_display }}
                    </div>
                    <p class="mt-1 font-mono text-[11px] text-muted-foreground">${{ report.summary.profit_usd }}</p>
                </div>
            </div>

            <!-- Daily Table -->
            <section class="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4">
                    <h2 class="text-base font-semibold">Daily Breakdown (UTC Completion Date)</h2>
                    <Button v-if="emptyDaysCount > 0" type="button" variant="ghost" size="sm" @click="showEmptyDays = !showEmptyDays">
                        {{ showEmptyDays ? 'Hide empty days' : `Show empty days (${emptyDaysCount})` }}
                    </Button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3 font-medium">UTC Date</th>
                                <th class="px-4 py-3 text-right font-medium">Gens</th>
                                <th class="px-4 py-3 text-right font-medium">User Spend</th>
                                <th class="px-4 py-3 text-right font-medium">Provider Cost</th>
                                <th class="px-4 py-3 text-right font-medium">Profit</th>
                                <th class="px-4 py-3 text-right font-medium">Pixelforge /v1/usage</th>
                                <th class="px-4 py-3 text-right font-medium">Match</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/70">
                            <tr v-for="day in visibleDailyRows" :key="day.date" class="hover:bg-muted/20">
                                <td class="px-4 py-2.5 font-mono font-medium">{{ day.date }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ day.generations }}</td>
                                <td class="px-4 py-2.5 text-right font-mono" :title="`$${day.user_spend_usd}`">${{ day.user_spend_usd }}</td>
                                <td class="px-4 py-2.5 text-right font-mono" :title="`$${day.provider_cost_usd}`">${{ day.provider_cost_usd }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-semibold text-emerald-600 dark:text-emerald-400">
                                    ${{ day.profit_usd }}
                                </td>
                                <td class="px-4 py-2.5 text-right font-mono text-muted-foreground">
                                    {{ day.pixelforge_cost_usd !== null ? `$${day.pixelforge_cost_usd}` : '—' }}
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    <span
                                        v-if="day.pixelforge_cost_usd !== null"
                                        class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :class="
                                            day.reconciled
                                                ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                : 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                        "
                                    >
                                        {{ day.reconciled ? 'Exact' : `Diff $${day.reconciliation_diff_usd}` }}
                                    </span>
                                    <span v-else class="text-muted-foreground">—</span>
                                </td>
                            </tr>
                            <tr v-if="visibleDailyRows.length === 0">
                                <td colspan="7" class="px-4 py-8 text-center text-muted-foreground">
                                    No activity recorded in this UTC date range.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Per-User Table -->
            <section class="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                <div class="border-b border-border px-5 py-4">
                    <h2 class="text-base font-semibold">Per-User Breakdown</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3 font-medium">User</th>
                                <th class="px-4 py-3 text-right font-medium">Succeeded Gens</th>
                                <th class="px-4 py-3 text-right font-medium">Credit Spend</th>
                                <th class="px-4 py-3 text-right font-medium">Provider Cost</th>
                                <th class="px-4 py-3 text-right font-medium">Profit</th>
                                <th class="px-4 py-3 text-right font-medium">Current Balance</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/70">
                            <tr v-for="u in report.users" :key="u.user_id" class="hover:bg-muted/20">
                                <td class="px-4 py-3">
                                    <div class="font-medium">{{ u.name }}</div>
                                    <div class="text-[11px] text-muted-foreground">{{ u.email }}</div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ u.generations }}</td>
                                <td class="px-4 py-3 text-right font-mono">${{ u.user_spend_usd }}</td>
                                <td class="px-4 py-3 text-right font-mono">${{ u.provider_cost_usd }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-emerald-600 dark:text-emerald-400">
                                    ${{ u.profit_usd }}
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ u.balance_display }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
