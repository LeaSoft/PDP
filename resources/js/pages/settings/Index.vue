<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import ProfessionalLevelBadge from '@/components/ProfessionalLevelBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AppLayout from '@/layouts/AppLayout.vue';
import { destroy, edit, update } from '@/routes/settings';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Lock } from 'lucide-vue-next';
import { ref } from 'vue';

const breadcrumbs = [{ title: 'Settings', href: edit().url }];

const page = usePage();
const auth = page.props.auth as { user: { name: string; email: string } };

const form = useForm({ name: auth.user.name });

function submit() {
    if (form.name.trim() === '') {
        form.setError('name', 'Enter your name');
        return;
    }
    form.patch(update().url, {
        preserveScroll: true,
        onSuccess: () => {
            const fresh = page.props.auth as { user: { name: string } };
            form.name = fresh.user.name;
            form.defaults({ name: fresh.user.name });
            notifySuccess('Profile saved');
        },
    });
}

const confirmOpen = ref(false);
const deleting = ref(false);

function onOpenChange(value: boolean) {
    if (!value && deleting.value) return;
    confirmOpen.value = value;
}

function confirmDelete() {
    if (deleting.value) return;
    deleting.value = true;
    router.delete(destroy().url, {
        onSuccess: () => router.flushAll(),
        onError: (errors) => {
            confirmOpen.value = false;
            notifyError(errors.account ?? 'Could not delete the account');
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
}
</script>

<template>
    <Head title="Settings" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-6">
            <h1 class="text-2xl font-semibold">Settings</h1>
            <p class="text-sm text-muted-foreground">Your profile</p>

            <div class="mt-6 max-w-xl space-y-5">
                <section class="rounded-xl border p-5">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold">Profile</h2>
                        <ProfessionalLevelBadge />
                    </div>

                    <form class="space-y-5" novalidate @submit.prevent="submit">
                        <div class="grid gap-2">
                            <Label for="name">
                                Name
                                <span
                                    class="text-destructive"
                                    aria-hidden="true"
                                    >*</span
                                >
                            </Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                name="name"
                                maxlength="255"
                                aria-required="true"
                                @input="form.clearErrors('name')"
                                autocomplete="name"
                            />
                            <div class="flex items-start justify-between gap-3">
                                <InputError :message="form.errors.name" />
                                <span
                                    class="ml-auto text-xs text-muted-foreground"
                                    >{{ form.name.length }} / 255</span
                                >
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label id="email-label">Email</Label>
                            <div
                                aria-labelledby="email-label"
                                role="group"
                                class="flex h-9 w-full items-center justify-between gap-2 rounded-md border bg-muted px-3 text-sm text-muted-foreground"
                            >
                                <span class="truncate">{{
                                    auth.user.email
                                }}</span>
                                <Lock
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Comes from your Google account.
                            </p>
                        </div>

                        <Button
                            type="submit"
                            data-test="update-profile-button"
                            :disabled="form.processing"
                            >Save</Button
                        >
                    </form>
                </section>

                <section
                    class="flex flex-wrap items-center justify-between gap-4 rounded-xl border p-5"
                >
                    <div>
                        <div class="font-semibold">Delete account</div>
                        <p class="text-sm text-muted-foreground">
                            Deletes your account and all of its data. This can’t
                            be undone.
                        </p>
                    </div>
                    <Button variant="destructive" @click="confirmOpen = true"
                        >Delete account</Button
                    >
                </section>
            </div>
        </div>

        <Dialog :open="confirmOpen" @update:open="onOpenChange">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete account?</DialogTitle>
                    <DialogDescription>
                        Your account, PDPs and progress entries will be deleted.
                        This action can’t be undone.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="deleting"
                        @click="confirmOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        variant="destructive"
                        data-test="confirm-delete-account"
                        :disabled="deleting"
                        @click="confirmDelete"
                        >Delete account</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
