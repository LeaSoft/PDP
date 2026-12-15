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
        <AppContent variant="sidebar" class="overflow-x-hidden md:border">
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
