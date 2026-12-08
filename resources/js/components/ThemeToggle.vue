<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';

const { appearance, updateAppearance } = useAppearance();

// Effective theme ('system' resolves to the class applied by initializeTheme/updateTheme)
const isDark = computed(() => {
    if (appearance.value === 'dark') return true;
    if (appearance.value === 'light') return false;
    if (typeof document !== 'undefined') {
        return document.documentElement.classList.contains('dark');
    }
    return false;
});

const label = computed(() =>
    isDark.value ? 'Switch to light theme' : 'Switch to dark theme',
);

function toggle() {
    updateAppearance(isDark.value ? 'light' : 'dark');
}
</script>

<template>
    <!-- Shows the theme it switches to: a moon in light mode, a sun in dark mode. -->
    <button
        type="button"
        :title="label"
        :aria-label="label"
        class="inline-grid size-9.5 place-items-center rounded-[10px] border bg-background text-foreground transition-colors hover:bg-muted"
        @click="toggle"
    >
        <Sun v-if="isDark" class="size-[18px]" />
        <Moon v-else class="size-[18px]" />
    </button>
</template>
