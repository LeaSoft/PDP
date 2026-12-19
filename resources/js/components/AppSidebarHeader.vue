<script setup lang="ts">
import ReadMore from '@/components/common/ReadMore.vue';
import NotificationBell from '@/components/notifications/NotificationBell.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { useSidebar } from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { PageBackLink } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft, Menu } from 'lucide-vue-next';

const page = usePage();

const DOCUMENTATION_URL =
    'https://leasoft.atlassian.net/wiki/spaces/LeaOrg/pages/170688519/Personal+Development+Plan+PDP';

const { toggleSidebar } = useSidebar();

defineProps<{
    title?: string;
    description?: string;
    back?: PageBackLink;
}>();
</script>

<template>
    <!-- Phones: the menu is a drawer behind the burger in this top bar. -->
    <div
        class="sticky top-0 z-20 flex items-center gap-2.5 border-b bg-background px-4 py-2.5 md:hidden"
        data-test="mobile-topbar"
    >
        <button
            type="button"
            class="inline-grid size-9.5 place-items-center rounded-[10px] border bg-background text-foreground hover:bg-muted"
            aria-label="Open menu"
            data-test="mobile-menu-button"
            @click="toggleSidebar()"
        >
            <Menu class="size-[18px]" />
        </button>
        <Link
            :href="dashboard()"
            class="flex items-center gap-2.5 text-base font-bold"
        >
            <svg
                viewBox="293 126 588 588"
                class="size-7 dark:brightness-150"
                aria-hidden="true"
            >
                <image href="/images/lea-soft.png" width="1188" height="1160" />
            </svg>
            PDP Tracker
        </Link>
    </div>

    <!-- On phones the tools wrap under the title, as in the prototype -->
    <header
        class="flex flex-wrap items-start gap-x-4 gap-y-3 px-4 pt-5 md:flex-nowrap md:px-6 md:pt-7"
    >
        <div class="min-w-0 basis-full md:flex-1 md:basis-auto">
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
                class="text-[23px] leading-tight font-semibold tracking-tight break-words md:text-[26px]"
            >
                {{ title }}
            </h1>
            <div
                v-if="$slots.meta"
                class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
            >
                <slot name="meta" />
            </div>
            <!-- A long description (e.g. of a PDP) is clamped to 5 lines -->
            <!-- keyed by the page: another PDP starts clamped, even with the same text -->
            <ReadMore
                v-if="description"
                :key="page.url"
                class="mt-1.5 max-w-3xl"
                text-class="text-[15px] text-muted-foreground"
                :text="description"
            />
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
