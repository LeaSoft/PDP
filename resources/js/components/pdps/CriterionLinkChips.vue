<script setup lang="ts">
// Link chips under a win criterion ("Postman: Environments"); open in a new tab.
import { linkLabel, type CriterionLink } from '@/utils/criteria';
import { Link2 } from 'lucide-vue-next';

defineProps<{ links?: CriterionLink[] }>();
</script>

<template>
    <span v-if="links?.length" class="mt-1 flex flex-wrap gap-1.5">
        <a
            v-for="l in links"
            :key="l.url"
            :href="l.url"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex max-w-full items-center gap-1 rounded-md bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 hover:bg-blue-100 hover:underline dark:bg-blue-950/50 dark:text-blue-300 dark:hover:bg-blue-900/50"
            :title="l.url"
            @click.stop
        >
            <Link2 class="size-3 shrink-0" aria-hidden="true" />
            <span class="truncate">{{ linkLabel(l) }}</span>
        </a>
    </span>
</template>
