<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import NotificationBell from '@/components/notifications/NotificationBell.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { PageBackLink } from '@/types';
import { Link } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft } from 'lucide-vue-next';

const DOCUMENTATION_URL =
    'https://leasoft.atlassian.net/wiki/spaces/LeaOrg/pages/170688519/Personal+Development+Plan+PDP';

defineProps<{
    title?: string;
    description?: string;
    back?: PageBackLink;
}>();
</script>

<template>
    <!-- Small screens: the sidebar is a drawer, so keep a bar to open it. -->
    <div
        class="sticky top-0 z-20 flex items-center gap-2 border-b bg-background px-4 py-2.5 md:hidden"
    >
        <SidebarTrigger class="size-9.5 rounded-[10px] border" />
        <AppLogo />
    </div>

    <header class="flex items-start gap-4 px-6 pt-7">
        <div class="min-w-0 flex-1">
            <Link
                v-if="back"
                :href="back.href"
                class="mb-2 inline-flex items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
            >
                <ChevronLeft class="size-4" />
                {{ back.label }}
            </Link>
            <h1
                v-if="title"
                class="text-[26px] leading-tight font-semibold tracking-tight break-words"
            >
                {{ title }}
            </h1>
            <div
                v-if="$slots.meta"
                class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
            >
                <slot name="meta" />
            </div>
            <p
                v-if="description"
                class="mt-1.5 max-w-3xl text-[15px] text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <div
            class="ml-auto flex shrink-0 items-center gap-2"
            data-tour="header-tools"
        >
            <ThemeToggle />
            <a
                :href="DOCUMENTATION_URL"
                target="_blank"
                rel="noopener noreferrer"
                title="Documentation"
                aria-label="Documentation"
                class="inline-grid size-9.5 place-items-center rounded-[10px] border bg-background text-foreground transition-colors hover:bg-muted"
            >
                <BookOpen class="size-[18px]" />
            </a>
            <NotificationBell />
        </div>
    </header>
</template>
