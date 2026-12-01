<script setup lang="ts">
import AuthenticatedSessionController from '@/actions/App/Http/Controllers/Auth/AuthenticatedSessionController';
import GoogleSignInButton from '@/components/GoogleSignInButton.vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { register } from '@/routes';
import { request } from '@/routes/password';
import type { AppPageProps } from '@/types';
import { Form, Head, usePage } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const page = usePage<AppPageProps>();
const features = computed(() => page.props.authFeatures);
// Set by the Google callback when PDP does not let the account in
const googleError = computed(() => page.props.errors?.google);
</script>

<template>
    <Head title="Log in" />
    <main
        v-if="!features.passwordLogin"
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
                :disabled="!features.googleLogin"
                class="h-11 gap-2.5 rounded-[10px] border-input text-[15px] font-semibold"
            />
            <p class="mt-3.5 text-[13px] text-muted-foreground">
                Use your @leasoft.org Google account.
            </p>
            <p
                v-if="!features.googleLogin"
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
    <AuthBase
        v-else
        title="Log in to your account"
        description="Enter your email and password below to log in"
    >
        <div
            v-if="status"
            class="mb-4 text-center text-sm font-medium text-green-600"
        >
            {{ status }}
        </div>

        <div v-if="features.googleLogin" class="flex flex-col gap-6">
            <div class="flex flex-col gap-3">
                <GoogleSignInButton />
                <InputError class="text-center" :message="googleError" />
            </div>

            <div
                class="flex items-center gap-3 text-xs text-muted-foreground uppercase"
            >
                <span class="h-px flex-1 bg-border" />
                or
                <span class="h-px flex-1 bg-border" />
            </div>
        </div>

        <Form
            v-bind="AuthenticatedSessionController.store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="grid gap-6">
                <div class="grid gap-2">
                    <Label for="email">Email address</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        required
                        autofocus
                        :tabindex="1"
                        autocomplete="email"
                        placeholder="email@example.com"
                    />
                    <InputError :message="errors.email" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between">
                        <Label for="password">Password</Label>
                        <TextLink
                            v-if="canResetPassword"
                            :href="request()"
                            class="text-sm"
                            :tabindex="5"
                        >
                            Forgot password?
                        </TextLink>
                    </div>
                    <Input
                        id="password"
                        type="password"
                        name="password"
                        required
                        :tabindex="2"
                        autocomplete="current-password"
                        placeholder="Password"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="flex items-center justify-between">
                    <Label for="remember" class="flex items-center space-x-3">
                        <Checkbox id="remember" name="remember" :tabindex="3" />
                        <span>Remember me</span>
                    </Label>
                </div>

                <Button
                    type="submit"
                    class="mt-4 w-full"
                    :tabindex="4"
                    :disabled="processing"
                    data-test="login-button"
                >
                    <LoaderCircle
                        v-if="processing"
                        class="h-4 w-4 animate-spin"
                    />
                    Log in
                </Button>
            </div>

            <div class="text-center text-sm text-muted-foreground">
                Don't have an account?
                <TextLink :href="register()" :tabindex="5">Sign up</TextLink>
            </div>
        </Form>
    </AuthBase>
</template>
