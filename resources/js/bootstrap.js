import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

/**
 * Lazily initialize Laravel Echo / Reverb only for authenticated or admin sessions,
 * and guarantee a non-local browser origin never attempts to reach localhost/127.0.0.1.
 */
window.ensureEcho = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    if (window.Echo) {
        return window.Echo;
    }

    try {
        const hostname = window.location.hostname;
        const isHttps = window.location.protocol === 'https:';
        const isLocalBrowser = ['localhost', '127.0.0.1', '[::1]'].includes(hostname);

        const configuredHost = import.meta.env.VITE_REVERB_HOST || '';
        const configuredIsLocal = ['', 'localhost', '127.0.0.1', '0.0.0.0'].includes(configuredHost);

        // Guard against local .env values leaking into HTTPS production builds
        const wsHost = !isLocalBrowser && configuredIsLocal ? hostname : (configuredHost || hostname);
        const useTls = isHttps || (isLocalBrowser && import.meta.env.VITE_REVERB_SCHEME === 'https');
        const configuredPort = import.meta.env.VITE_REVERB_PORT ? Number(import.meta.env.VITE_REVERB_PORT) : null;
        const wsPort = !isLocalBrowser && configuredIsLocal ? (useTls ? 443 : 80) : (configuredPort || (useTls ? 443 : 80));

        window.Echo = new Echo({
            broadcaster: 'reverb',
            key: import.meta.env.VITE_REVERB_APP_KEY || 'laptech-app-key',
            wsHost,
            wsPort,
            wssPort: wsPort,
            forceTLS: useTls,
            enabledTransports: ['ws', 'wss'],
        });

        return window.Echo;
    } catch (e) {
        console.warn('Echo initialization skipped:', e);
        return null;
    }
};

if (typeof window !== 'undefined' && typeof document !== 'undefined') {
    const shouldAutoConnect =
        window.location.pathname.startsWith('/admin') ||
        Boolean(document.querySelector('meta[name="reverb-enabled"][content="1"]'));

    if (shouldAutoConnect) {
        window.ensureEcho();
    }
}
