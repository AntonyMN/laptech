import { createInertiaApp } from '@inertiajs/vue3';
import createServer from '@inertiajs/vue3/server';
import { renderToString } from '@vue/server-renderer';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createSSRApp, h } from 'vue';
import { createPinia } from 'pinia';
import { ZiggyVue } from 'ziggy-js';

import { formatCurrency } from './composables/useCurrency';

const appName = import.meta.env.VITE_APP_NAME || 'Laptech Solutions';

createServer((page) =>
    createInertiaApp({
        page,
        render: renderToString,
        title: (title) => {
            if (!title) return appName;
            return title.toLowerCase().includes('laptech') ? title : `${title} — ${appName}`;
        },
        resolve: (name) =>
            resolvePageComponent(
                `./Pages/${name}.vue`,
                import.meta.glob('./Pages/**/*.vue'),
            ),
        setup({ App, props, plugin }) {
            const pinia = createPinia();
            const app = createSSRApp({ render: () => h(App, props) })
                .use(plugin)
                .use(pinia)
                .use(ZiggyVue, {
                    ...page.props.ziggy,
                    location: new URL(page.props.ziggy.location),
                });
            app.config.globalProperties.$currency = formatCurrency;
            return app;
        },
    }),
);
