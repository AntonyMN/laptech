import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { createPinia } from 'pinia';
import { route as ziggyRoute } from 'ziggy-js';

import toastr from 'toastr';
import Swal from 'sweetalert2';
import { formatCurrency } from './composables/useCurrency';

window.toastr = toastr;
window.Swal = Swal;

// Configure toastr
toastr.options = {
    "closeButton": true,
    "progressBar": true,
    "positionClass": "toast-top-right",
};

const appName = import.meta.env.VITE_APP_NAME || 'Laptech Solutions';

createInertiaApp({
    title: (title) => {
        if (!title) return appName;
        return title.toLowerCase().includes('laptech') ? title : `${title} — ${appName}`;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        const pinia = createPinia();

        const ziggyConfig = {
            ...(props.initialPage?.props?.ziggy || {}),
        };
        if (ziggyConfig.location) {
            ziggyConfig.location = new URL(ziggyConfig.location);
        }

        const syncZiggyFromPage = (pageZiggy) => {
            if (!pageZiggy || !pageZiggy.routes) return;
            Object.assign(ziggyConfig, pageZiggy);
            if (pageZiggy.location) {
                ziggyConfig.location = new URL(pageZiggy.location);
            }
        };

        router.on('navigate', (event) => syncZiggyFromPage(event.detail?.page?.props?.ziggy));
        router.on('success', (event) => syncZiggyFromPage(event.detail?.page?.props?.ziggy));

        const app = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(pinia);

        // Read live $page.props.ziggy so login/logout SPA transitions immediately update available routes
        const liveRoute = (name, params, absolute, config) => {
            const activeZiggy = app.config.globalProperties.$page?.props?.ziggy;
            if (!config && activeZiggy) {
                syncZiggyFromPage(activeZiggy);
            }
            return ziggyRoute(name, params, absolute, config || ziggyConfig);
        };

        app.config.globalProperties.route = liveRoute;
        app.provide('route', liveRoute);
        if (typeof window !== 'undefined') {
            window.route = liveRoute;
        }

        // Make toastr, Swal and $currency available in Vue components
        app.config.globalProperties.$toastr = toastr;
        app.config.globalProperties.$swal = Swal;
        app.config.globalProperties.$currency = formatCurrency;

        return app.mount(el);
    },
    progress: {
        color: '#008080',
    },
});
