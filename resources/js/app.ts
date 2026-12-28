import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, Fragment, h } from 'vue';
import TourOffer from './components/tour/TourOffer.vue';
import TourOverlay from './components/tour/TourOverlay.vue';
import { initializeTheme } from './composables/useAppearance';
import { installSessionGuard } from './lib/sessionGuard';

// Before the first page asks the server for anything
installSessionGuard();

// Product name in the browser tab, e.g. "PDP List · PDP Tracker"
const appName = 'PDP Tracker';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        createApp({
            render: () =>
                h(Fragment, [h(App, props), h(TourOverlay), h(TourOffer)]),
        })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();
