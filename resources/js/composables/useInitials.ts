import { initials } from '@/utils/initials';

export function getInitials(fullName?: string): string {
    return initials({ name: fullName });
}

export function useInitials() {
    return { getInitials };
}
