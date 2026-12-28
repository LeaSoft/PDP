<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import ImpersonationBanner from '@/components/admin/ImpersonationBanner.vue';
import type { PageHeaderProps } from '@/types';

defineProps<PageHeaderProps>();
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <!-- min-w-0: as a flex item the content would otherwise grow to its widest
             child (a wide admin table, a long title) and push the page sideways -->
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip md:border">
            <ImpersonationBanner />
            <AppSidebarHeader
                :title="title"
                :description="description"
                :back="back"
            >
                <template v-if="$slots['header-meta']" #meta>
                    <slot name="header-meta" />
                </template>
            </AppSidebarHeader>
            <slot />
        </AppContent>
    </AppShell>
</template>
