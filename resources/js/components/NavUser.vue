<script setup lang="ts">
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useSidebar } from '@/components/ui/sidebar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useInitials } from '@/composables/useInitials';
import { logout } from '@/routes';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage();
// computed so the name follows a profile save
const user = computed(() => page.props.auth.user);
const { getInitials } = useInitials();
const { isMobile, state } = useSidebar();

const handleLogout = () => {
    router.flushAll();
};
</script>

<template>
    <div
        class="flex items-center gap-2 px-1 py-1 group-data-[collapsible=icon]:flex-col group-data-[collapsible=icon]:px-0"
        data-test="sidebar-user-card"
    >
        <Avatar
            class="size-8 shrink-0 overflow-hidden rounded-lg border border-sidebar-border"
        >
            <AvatarImage
                v-if="user.avatar"
                :src="user.avatar"
                :alt="user.name"
            />
            <AvatarFallback
                class="rounded-lg bg-background text-xs font-semibold text-foreground"
            >
                {{ getInitials(user.name) }}
            </AvatarFallback>
        </Avatar>

        <div
            class="grid min-w-0 flex-1 text-left text-sm leading-tight group-data-[collapsible=icon]:hidden"
        >
            <span class="truncate font-semibold">{{ user.name }}</span>
            <span
                class="truncate text-xs text-muted-foreground"
                :title="user.email"
                >{{ user.email }}</span
            >
        </div>

        <Tooltip>
            <TooltipTrigger as-child>
                <Link
                    :href="logout()"
                    as="button"
                    aria-label="Log out"
                    class="flex size-8 shrink-0 items-center justify-center rounded-md border border-sidebar-border bg-background text-foreground transition-colors hover:bg-sidebar-accent focus-visible:ring-2 focus-visible:ring-sidebar-ring focus-visible:outline-hidden"
                    data-test="logout-button"
                    @click="handleLogout"
                >
                    <LogOut class="size-4" />
                </Link>
            </TooltipTrigger>
            <TooltipContent
                :side="state === 'collapsed' && !isMobile ? 'right' : 'top'"
            >
                Log out
            </TooltipContent>
        </Tooltip>
    </div>
</template>
