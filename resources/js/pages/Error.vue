<script setup lang="ts">
// A page the user may not open (403) or that doesn't exist (404), in the app layout
// with a way back, instead of the bare framework error page. See bootstrap/app.php.
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ status: number }>();

const text = computed(() =>
    props.status === 403
        ? {
              title: 'No access to this page',
              description:
                  'This page is for admins or moderators. Ask an admin if you need access.',
          }
        : {
              title: 'Page not found',
              description:
                  'The link may be wrong, or the page was moved or deleted.',
          },
);
</script>

<template>
    <Head :title="text.title" />
    <AppLayout :title="text.title" :description="text.description">
        <div class="p-4 md:p-6" data-test="error-page">
            <Button as-child>
                <Link href="/dashboard">Go to Dashboard</Link>
            </Button>
        </div>
    </AppLayout>
</template>
