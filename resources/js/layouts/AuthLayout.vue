<script setup lang="ts">
import StartingLevelDialog from '@/components/StartingLevelDialog.vue';
import Toaster from '@/components/ui/Toaster.vue';
import BaseAuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <BaseAuthLayout :title="title" :description="description">
        <slot />

        <Toaster />
        <StartingLevelDialog />
    </BaseAuthLayout>
</template>
