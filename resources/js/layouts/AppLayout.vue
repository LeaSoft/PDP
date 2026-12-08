<script setup lang="ts">
import StartingLevelDialog from '@/components/StartingLevelDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import Toaster from '@/components/ui/Toaster.vue';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { PageHeaderProps } from '@/types';

defineProps<PageHeaderProps>();
</script>

<template>
    <AppLayout :title="title" :description="description" :back="back">
        <template v-if="$slots['header-meta']" #header-meta>
            <slot name="header-meta" />
        </template>
        <slot />
        <Toaster />
        <ConfirmDialog />

        <StartingLevelDialog />
    </AppLayout>
</template>
