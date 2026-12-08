<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
    useSidebar,
} from '@/components/ui/sidebar';
import { usePendingApprovalsCount } from '@/composables/usePendingApprovalsCount';
import { fetchJson } from '@/lib/csrf';
import { urlIsActive } from '@/lib/utils';
import { dashboard } from '@/routes';
import { edit as settings } from '@/routes/settings';
import { useTour } from '@/tour/useTour';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    Compass,
    GraduationCap,
    Layers,
    LayoutGrid,
    List,
    Settings,
    Shield,
    Users,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import AppLogo from './AppLogo.vue';

// Mentees List is shown to mentors only. Cached per tab so the item does not flicker on navigation.
const CURATOR_STATUS_CACHE_KEY = 'pdp:is_curator';

function readCuratorStatusCache(): boolean {
    try {
        return sessionStorage.getItem(CURATOR_STATUS_CACHE_KEY) === '1';
    } catch {
        return false;
    }
}

function writeCuratorStatusCache(value: boolean) {
    try {
        sessionStorage.setItem(CURATOR_STATUS_CACHE_KEY, value ? '1' : '0');
    } catch {
        // Ignore storage errors; runtime state still works.
    }
}

const isCurator = ref(readCuratorStatusCache());

const { start: startTour } = useTour();
const page = usePage<{
    auth: { user: { super_admin?: boolean; is_moderator?: boolean } | null };
}>();
const isSuperAdmin = computed(() => !!page.props.auth?.user?.super_admin);
const isModerator = computed(() => !!page.props.auth?.user?.is_moderator);
const { pendingApprovalsCount, loadPendingApprovalsCount } =
    usePendingApprovalsCount();

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
        {
            // Entries waiting for my approval as a mentor; 0 hides the badge
            title: 'PDP List',
            href: '/pdps',
            icon: List,
            badge: pendingApprovalsCount.value,
        },
    ];

    // Until PDP List has its Mentees tab (task 6.2), mentors open their mentees here
    if (isCurator.value) {
        items.push({
            title: 'Mentees List',
            href: '/curator/mentees',
            icon: Users,
        });
    }

    items.push({
        title: 'Skill Templates',
        href: '/pdps/templates',
        icon: Layers,
    });

    if (isModerator.value) {
        items.push({
            title: 'User Levels',
            href: '/users/levels',
            icon: GraduationCap,
        });
    }

    // Admin panel is for super admins only and stays last
    if (isSuperAdmin.value) {
        items.push({
            title: 'Admin panel',
            href: '/admin',
            icon: Shield,
        });
    }

    return items;
});

const settingsActive = computed(() => urlIsActive(settings(), page.url));

// Only mentors have entries to approve, so the count is loaded for them only
async function checkCuratorStatus() {
    try {
        const shared = await fetchJson('/pdps.shared.json');
        const next = Array.isArray(shared) && shared.length > 0;
        isCurator.value = next;
        writeCuratorStatusCache(next);
        if (next) await loadPendingApprovalsCount();
    } catch {
        // Keep the cached value on a transient failure
        if (isCurator.value) await loadPendingApprovalsCount();
    }
}

onMounted(() => {
    checkCuratorStatus();
});

const { state: sidebarState, toggleSidebar } = useSidebar();
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader class="relative">
            <!-- Collapse toggle on the sidebar's edge (desktop only; mobile uses the top bar). -->
            <button
                type="button"
                class="absolute top-6 -right-[29px] z-20 hidden size-6.5 place-items-center rounded-full border border-input bg-background text-foreground shadow-xs transition-colors hover:bg-muted md:grid"
                :title="
                    sidebarState === 'collapsed'
                        ? 'Expand sidebar'
                        : 'Collapse sidebar'
                "
                :aria-label="
                    sidebarState === 'collapsed'
                        ? 'Expand sidebar'
                        : 'Collapse sidebar'
                "
                data-test="sidebar-edge-toggle"
                @click="toggleSidebar()"
            >
                <ChevronRight
                    v-if="sidebarState === 'collapsed'"
                    class="size-3.5"
                />
                <ChevronLeft v-else class="size-3.5" />
            </button>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        class="h-14 group-data-[collapsible=icon]:h-8!"
                        as-child
                    >
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        tooltip="Product tour"
                        data-tour="tour-button"
                        @click="startTour()"
                    >
                        <Compass />
                        <span>Product tour</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        tooltip="Settings"
                        :is-active="settingsActive"
                    >
                        <Link :href="settings()">
                            <Settings />
                            <span>Settings</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarSeparator class="mx-0" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
