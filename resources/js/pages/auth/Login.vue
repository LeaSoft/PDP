<script setup lang="ts">
import GoogleSignInButton from '@/components/GoogleSignInButton.vue';
import InputError from '@/components/InputError.vue';
import { Card } from '@/components/ui/card';
import type { AppPageProps } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{ googleConfigured: boolean }>();

const page = usePage<AppPageProps>();
const googleError = computed(() => page.props.errors?.google);
</script>

<template>
    <Head title="Log in" />
    <main
        class="grid min-h-svh place-items-center bg-neutral-50 p-5 dark:bg-background"
    >
        <Card
            class="w-full max-w-[400px] items-center gap-0 px-[30px] py-[34px] text-center"
        >
            <!-- The square viewBox frames the mark above the wordmark in the shared logo. -->
            <svg
                viewBox="293 126 588 588"
                class="mb-2.5 size-[60px]"
                aria-hidden="true"
            >
                <image href="/images/lea-soft.png" width="1188" height="1160" />
            </svg>
            <h1 class="text-[22px] leading-snug font-semibold">PDP Tracker</h1>
            <p class="mt-0.5 mb-6 text-sm text-muted-foreground">by LeaSoft</p>
            <GoogleSignInButton
                :disabled="!googleConfigured"
                class="h-11 gap-2.5 rounded-[10px] border-input text-[15px] font-semibold"
            />
            <p class="mt-3.5 text-[13px] text-muted-foreground">
                Use your @leasoft.org Google account.
            </p>
            <p
                v-if="!googleConfigured"
                class="mt-3 text-sm text-muted-foreground"
            >
                Google sign-in is not configured yet. Please contact an
                administrator.
            </p>
            <InputError
                v-if="googleError"
                role="alert"
                class="mt-3"
                :message="googleError"
            />
        </Card>
    </main>
</template>
