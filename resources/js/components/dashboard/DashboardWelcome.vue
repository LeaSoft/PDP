<script setup lang="ts">
import LevelStrip from '@/components/dashboard/LevelStrip.vue';
import { Button } from '@/components/ui/button';
import { Link, usePage } from '@inertiajs/vue3';
import { List, Plus, User } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage();
const name = computed(
    () =>
        (page.props.auth as { user: { name: string } | null } | undefined)?.user
            ?.name ?? '',
);
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold">Welcome, {{ name }}</h1>
            <p class="text-muted-foreground">
                PDP Tracker helps you plan your growth and support the
                colleagues you mentor.
            </p>
        </div>

        <LevelStrip />

        <div class="grid gap-5 lg:grid-cols-2">
            <section class="rounded-xl border p-5">
                <div
                    class="mb-3 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
                >
                    <List class="size-5" />
                </div>
                <h2 class="text-[17px] font-semibold">
                    Start your growth plan
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Create a PDP with the skills you want to grow. Your mentor
                    approves your progress entries, and they go to the annex for
                    the review.
                </p>
                <div class="mt-5 flex flex-wrap gap-2.5">
                    <Button as-child>
                        <Link href="/pdps?create=1">
                            <Plus />
                            Add PDP
                        </Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <Link href="/pdps/templates"
                            >Browse Skill Templates</Link
                        >
                    </Button>
                </div>
            </section>

            <section class="rounded-xl border p-5">
                <div
                    class="mb-3 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
                >
                    <User class="size-5" />
                </div>
                <h2 class="text-[17px] font-semibold">My Mentees</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    When a colleague adds you as a mentor, their PDPs and the
                    progress entries waiting for your approval appear here. You
                    can also create a PDP for a mentee yourself.
                </p>
                <div class="mt-5 flex flex-wrap gap-2.5">
                    <Button variant="outline" as-child>
                        <Link href="/pdps?create=1">
                            <Plus />
                            Create a PDP for a mentee
                        </Link>
                    </Button>
                </div>
            </section>
        </div>
    </div>
</template>
