<script setup lang="ts">
import StartingLevelDialog from '@/components/StartingLevelDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import Toaster from '@/components/ui/Toaster.vue';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <slot />
        <Toaster />
        <ConfirmDialog />

        <StartingLevelDialog />
    </AppLayout>
</template>
