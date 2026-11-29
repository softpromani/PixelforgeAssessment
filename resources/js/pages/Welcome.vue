<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, Coins, ShieldCheck, Sparkles } from 'lucide-vue-next';
</script>

<template>
    <Head title="Pixelforge Studio" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header class="border-b border-border/70">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                <div class="flex items-center gap-2.5">
                    <div
                        class="flex size-8 items-center justify-center rounded-lg bg-gradient-to-br from-violet-600 to-indigo-600 text-white"
                    >
                        <Sparkles class="size-4" />
                    </div>
                    <span class="font-semibold tracking-tight">Pixelforge Studio</span>
                </div>

                <nav class="flex items-center gap-3">
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="route('login')">Log in</Link>
                    </Button>
                    <Button size="sm" as-child>
                        <Link :href="route('register')">Create account</Link>
                    </Button>
                </nav>
            </div>
        </header>

        <main class="mx-auto flex w-full max-w-6xl flex-1 flex-col justify-center px-6 py-16">
            <div class="grid items-center gap-12 lg:grid-cols-12">
                <div class="space-y-6 lg:col-span-7">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted/50 px-3 py-1 text-xs font-medium">
                        <Sparkles class="size-3.5 text-primary" />
                        PromptEdit Senior Product Engineer Assessment
                    </span>

                    <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">
                        Exact-precision AI image generation & usage billing.
                    </h1>

                    <p class="max-w-xl text-base leading-relaxed text-muted-foreground">
                        Generate artwork through Pixelforge with transparent upfront token cost estimates, atomic credit holds,
                        idempotent webhook reconciliation, and exact 9-decimal nanodollar accounting.
                    </p>

                    <div class="flex flex-wrap gap-3">
                        <Button size="lg" as-child>
                            <Link :href="route('login')">
                                Open Studio
                                <ArrowRight class="ml-2 size-4" />
                            </Link>
                        </Button>
                        <Button size="lg" variant="outline" as-child>
                            <Link :href="route('register')">Register New Account</Link>
                        </Button>
                    </div>
                </div>

                <div class="space-y-4 rounded-2xl border border-border bg-card p-6 shadow-sm lg:col-span-5">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-muted-foreground">Architecture Highlights</h2>
                    <ul class="space-y-4 text-sm">
                        <li class="flex items-start gap-3">
                            <Coins class="mt-0.5 size-5 shrink-0 text-primary" />
                            <div>
                                <div class="font-medium">Exact Nanodollar Ledger</div>
                                <p class="text-xs text-muted-foreground">
                                    Integer arithmetic (10⁻⁹ USD) with creation-time rate snapshots, +25% markup, and $0 billing on failure.
                                </p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <ShieldCheck class="mt-0.5 size-5 shrink-0 text-emerald-500" />
                            <div>
                                <div class="font-medium">Resilient Webhooks & Idempotency</div>
                                <p class="text-xs text-muted-foreground">
                                    HMAC-SHA256 raw-body verification, deduplication by event ID, monotonic status transitions, and retry backoff.
                                </p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <CheckCircle2 class="mt-0.5 size-5 shrink-0 text-sky-500" />
                            <div>
                                <div class="font-medium">1:1 Provider Reconciliation</div>
                                <p class="text-xs text-muted-foreground">
                                    Operator report grouped by UTC completion day and reconciled directly against <code class="font-mono">/v1/usage</code>.
                                </p>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </main>
    </div>
</template>
