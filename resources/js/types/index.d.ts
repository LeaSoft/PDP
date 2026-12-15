import { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';

export interface Auth {
    user: User;
    googleLinked: boolean;
    /** "Login as": the super admin behind this session, else null */
    impersonator?: { id: number; name: string; email: string } | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    badge?: number;
}

export type AppPageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    sidebarOpen: boolean;
};

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    is_moderator: boolean;
    super_admin?: boolean;
    pro_level_key: string | null;
    current_level_key: string | null;
    tour_seen_at?: string | null;
    created_at: string;
    updated_at: string;
}

export type BreadcrumbItemType = BreadcrumbItem;

/** Link shown above the page title, e.g. "‹ PDP List" on a nested page. */
export interface PageBackLink {
    label: string;
    href: string;
}

export interface PageHeaderProps {
    title?: string;
    description?: string;
    back?: PageBackLink;
}
