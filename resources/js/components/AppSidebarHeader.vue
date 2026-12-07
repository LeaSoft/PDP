<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import NotificationBell from '@/components/notifications/NotificationBell.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItemType } from '@/types';
import { BookOpen } from 'lucide-vue-next';

const DOCUMENTATION_URL =
    'https://leasoft.atlassian.net/wiki/spaces/LeaOrg/pages/170688519/Personal+Development+Plan+PDP';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItemType[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <div class="flex items-center gap-2" data-tour="header-tools">
            <a
                :href="DOCUMENTATION_URL"
                target="_blank"
                rel="noopener noreferrer"
                title="Documentation"
                class="inline-flex items-center gap-2 rounded-xl border border-black/5 bg-white px-3 py-1.5 text-sm font-normal text-[#1b1b18] shadow-[0_1px_0_rgba(0,0,0,0.04),0_1px_2px_rgba(0,0,0,0.05)] transition-colors hover:bg-[#f7f7f5] dark:border-white/10 dark:bg-[#161615] dark:text-[#EDEDEC] dark:hover:bg-[#1b1b1a]"
            >
                <BookOpen class="h-4 w-4 text-[#6b7280] dark:text-[#A1A09A]" />
                <span class="hidden sm:inline">Documentation</span>
            </a>
            <ThemeToggle />
            <NotificationBell />
        </div>
    </header>
</template>
