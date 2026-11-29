<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, CreditTransactionItem, SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDownRight, ArrowUpRight, CreditCard, Lock, Plus, ShieldCheck, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

const props = defineProps<{
    transactions: {
        data: CreditTransactionItem[];
        links: PaginationLink[];
    };
    presets: number[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Credits', href: '/credits' }];

const page = usePage<SharedData>();
const wallet = computed(() => page.props.auth.wallet);

const form = useForm({
    amount_usd: '10.00',
});

const buyPreset = (amount: number) => {
    form.amount_usd = amount.toFixed(2);
    submit();
};

const submit = () => {
    form.post(route('credits.store'), {
        preserveScroll: true,
    });
};

const formatDate = (iso: string | null) => {
    if (!iso) return '—';
    return new Date(iso).toLocaleString();
};
</script>

<template>
    <Head title="Credits" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Credits & Billing Ledger</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    1 credit = $1.00 USD. All transactions are stored in exact nanodollars with no rounding drift.
                </p>
            </div>

            <!-- Balance Cards -->
            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                        <span>Available to Spend</span>
                        <Wallet class="size-4 text-primary" />
                    </div>
                    <div class="mt-2 font-mono text-3xl font-bold tracking-tight" :title="`Exact: $${wallet?.available_usd}`">
                        {{ wallet?.available_display ?? '$0.00' }}
                    </div>
                    <p class="mt-1 font-mono text-[11px] text-muted-foreground">
                        Exact: ${{ wallet?.available_usd ?? '0.000000000' }}
                    </p>
                </div>

                <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                        <span>Held for In-Flight Jobs</span>
                        <Lock class="size-4 text-amber-500" />
                    </div>
                    <div class="mt-2 font-mono text-3xl font-bold tracking-tight" :title="`Exact: $${wallet?.reserved_usd}`">
                        ${{ Number(wallet?.reserved_usd ?? 0).toFixed(4) }}
                    </div>
                    <p class="mt-1 text-[11px] text-muted-foreground">Released automatically on completion or failure</p>
                </div>

                <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                        <span>Settled Ledger Balance</span>
                        <ShieldCheck class="size-4 text-emerald-500" />
                    </div>
                    <div class="mt-2 font-mono text-3xl font-bold tracking-tight" :title="`Exact: $${wallet?.balance_usd}`">
                        {{ wallet?.balance_display ?? '$0.00' }}
                    </div>
                    <p class="mt-1 font-mono text-[11px] text-muted-foreground">
                        Exact: ${{ wallet?.balance_usd ?? '0.000000000' }}
                    </p>
                </div>
            </div>

            <!-- Buy Credits Panel -->
            <section class="rounded-xl border border-border bg-card p-5 shadow-sm">
                <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <CreditCard class="size-4 text-primary" />
                            <h2 class="text-base font-semibold">Buy Credits (Simulated)</h2>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Demo top-up — no real payment is processed. Credits are immediately added to your ledger.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-for="preset in props.presets"
                            :key="preset"
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="form.processing"
                            @click="buyPreset(preset)"
                        >
                            <Plus class="mr-1 size-3.5" />
                            ${{ preset }}
                        </Button>
                    </div>
                </div>

                <form class="mt-4 flex flex-wrap items-end gap-3 border-t border-border/60 pt-4" @submit.prevent="submit">
                    <div class="w-48 space-y-1.5">
                        <Label for="amount_usd" class="text-xs">Custom Amount (USD)</Label>
                        <Input
                            id="amount_usd"
                            v-model="form.amount_usd"
                            type="number"
                            step="0.01"
                            min="1"
                            max="1000"
                            required
                        />
                        <InputError :message="form.errors.amount_usd" />
                    </div>
                    <Button type="submit" :disabled="form.processing">
                        <Plus class="mr-1.5 size-4" />
                        Buy Credits
                    </Button>
                </form>
            </section>

            <!-- Ledger Table -->
            <section class="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                <div class="border-b border-border px-5 py-4">
                    <h2 class="text-base font-semibold">Transaction Ledger</h2>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                            <tr>
                                <th class="px-5 py-3 font-medium">Type</th>
                                <th class="px-5 py-3 font-medium">Description</th>
                                <th class="px-5 py-3 text-right font-medium">Amount</th>
                                <th class="px-5 py-3 text-right font-medium">Balance After</th>
                                <th class="px-5 py-3 text-right font-medium">Date</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/70">
                            <tr v-for="tx in transactions.data" :key="tx.id" class="hover:bg-muted/20">
                                <td class="px-5 py-3">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            tx.amount_nanodollars >= 0
                                                ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'
                                                : 'bg-zinc-500/12 text-foreground'
                                        "
                                    >
                                        <ArrowUpRight v-if="tx.amount_nanodollars >= 0" class="size-3" />
                                        <ArrowDownRight v-else class="size-3" />
                                        {{ tx.type === 'top_up' ? 'Top Up' : 'Generation' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-xs">{{ tx.description }}</td>
                                <td
                                    class="px-5 py-3 text-right font-mono text-xs font-semibold"
                                    :class="tx.amount_nanodollars >= 0 ? 'text-emerald-600 dark:text-emerald-400' : ''"
                                    :title="`Exact: $${tx.amount_usd}`"
                                >
                                    {{ tx.amount_nanodollars >= 0 ? '+' : '' }}{{ tx.amount_display }}
                                </td>
                                <td
                                    class="px-5 py-3 text-right font-mono text-xs text-muted-foreground"
                                    :title="`Exact: $${tx.balance_after_usd}`"
                                >
                                    {{ tx.balance_after_display }}
                                </td>
                                <td class="px-5 py-3 text-right text-xs text-muted-foreground">
                                    {{ formatDate(tx.created_at) }}
                                </td>
                            </tr>
                            <tr v-if="transactions.data.length === 0">
                                <td colspan="5" class="px-5 py-10 text-center text-xs text-muted-foreground">
                                    No credit transactions yet. Use the "Buy Credits" panel above to get started.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <nav v-if="transactions.links.length > 3" class="flex flex-wrap items-center justify-center gap-1.5 border-t border-border p-3">
                    <template v-for="(link, idx) in transactions.links" :key="idx">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            class="rounded-md border px-2.5 py-1 text-xs font-medium"
                            :class="link.active ? 'border-primary bg-primary text-primary-foreground' : 'border-border hover:bg-muted'"
                        >
                            <span v-html="link.label" />
                        </Link>
                    </template>
                </nav>
            </section>
        </div>
    </AppLayout>
</template>
