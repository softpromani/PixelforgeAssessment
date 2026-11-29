<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem, SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BarChart3, History, PlusCircle, Sparkles, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);
const wallet = computed(() => page.props.auth.wallet);

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Studio',
            href: '/studio',
            icon: Sparkles,
        },
        {
            title: 'History',
            href: '/history',
            icon: History,
        },
        {
            title: 'Credits',
            href: '/credits',
            icon: Wallet,
        },
    ];

    if (user.value?.is_admin) {
        items.push({
            title: 'Operator Report',
            href: '/admin/report',
            icon: BarChart3,
        });
    }

    return items;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('studio')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <div
                v-if="wallet"
                class="mx-2 mb-2 rounded-lg border border-sidebar-border bg-sidebar-accent/40 p-3 group-data-[collapsible=icon]:hidden"
            >
                <div class="flex items-center justify-between text-xs text-muted-foreground">
                    <span>Available Credits</span>
                    <span
                        v-if="wallet.reserved_nanodollars > 0"
                        class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-medium text-amber-600 dark:text-amber-400"
                    >
                        Held
                    </span>
                </div>
                <div class="mt-1 font-mono text-lg font-semibold tracking-tight" :title="`Exact: $${wallet.available_usd}`">
                    {{ wallet.available_display }}
                </div>
                <Link
                    :href="route('credits')"
                    class="mt-2 inline-flex w-full items-center justify-center gap-1.5 rounded-md bg-primary px-2.5 py-1.5 text-xs font-medium text-primary-foreground transition hover:bg-primary/90"
                >
                    <PlusCircle class="size-3.5" />
                    Buy credits
                </Link>
            </div>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
