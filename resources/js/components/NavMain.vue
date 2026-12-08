<script setup lang="ts">
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { activeNavHref, pathOf, toUrl } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

import { computed } from 'vue';

const props = defineProps<{
    items: NavItem[];
}>();

const page = usePage();
// One highlighted item: nested pages (/pdps/5) highlight their section (PDP List)
const activeHref = computed(() =>
    activeNavHref(
        props.items.map((i) => i.href),
        page.url,
    ),
);
function isActive(item: NavItem) {
    return pathOf(toUrl(item.href)) === activeHref.value;
}
</script>

<template>
    <SidebarGroup>
        <SidebarMenu>
            <SidebarMenuItem
                v-for="item in items"
                :key="item.title"
                class="relative"
            >
                <SidebarMenuButton
                    as-child
                    :is-active="isActive(item)"
                    :tooltip="item.title"
                >
                    <Link :href="item.href">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>

                <!-- Badge over icon (only collapsed sidebar) -->
                <span
                    v-if="item.badge && item.badge > 0"
                    class="pointer-events-none absolute top-0 right-0 z-10 hidden translate-x-1/4 -translate-y-1/4 items-center justify-center rounded-full bg-amber-700 px-1 text-[10px] leading-tight font-bold text-white group-data-[collapsible=icon]:flex"
                    style="min-width: 1.125rem; height: 1.125rem"
                >
                    {{ item.badge > 9 ? '9+' : item.badge }}
                </span>

                <!-- Badge for expanded state -->
                <SidebarMenuBadge
                    v-if="item.badge && item.badge > 0"
                    class="rounded-full bg-amber-700 px-1.5 font-semibold text-white peer-hover/menu-button:text-white peer-data-[active=true]/menu-button:text-white"
                >
                    {{ item.badge > 9 ? '9+' : item.badge }}
                </SidebarMenuBadge>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
