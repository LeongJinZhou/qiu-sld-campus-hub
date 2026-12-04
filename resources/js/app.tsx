import '../css/app.css';

import PageErrorBoundary from '@/Components/PageErrorBoundary';
import { requestWhenFree } from '@/lib/busy';
import { installMotion } from '@/lib/motion';
import { url } from '@/lib/url';
import { createInertiaApp, http, router } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';

const pages = import.meta.glob<{ default: ComponentType }>('./Pages/**/*.tsx');

// A busy host (503 "Campus Hub is busy") gets every visit, form post and reload again after a short wait, so people
// never see the white "busy" box (resources/js/lib/busy.ts).
const inertiaClient = http.getClient();
http.setClient({ request: (config) => requestWhenFree(() => inertiaClient.request(config)) });

createInertiaApp({
    title: (title) => (title ? `${title} · QIU SLD Campus Hub` : 'QIU SLD Campus Hub'),
    resolve: async (name) => {
        const page = pages[`./Pages/${name}.tsx`];
        if (!page) throw new Error(`Page not found: ${name}`);
        try {
            const loaded = (await page()).default;
            sessionStorage.removeItem('page-reloaded');
            return loaded;
        } catch (error) {
            // The page's code did not download: reload once for the latest copy, else show why (never a black screen).
            if (!sessionStorage.getItem('page-reloaded')) {
                sessionStorage.setItem('page-reloaded', '1');
                window.location.reload();
            }
            const Failed: ComponentType = () => {
                throw error instanceof Error ? error : new Error(String(error));
            };
            return Failed;
        }
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <PageErrorBoundary>
                <App {...props} />
            </PageErrorBoundary>,
        );
        installMotion();
    },
    progress: { color: '#E01CEB' },
});

// The theme belongs to whoever is signed in: after every visit the page takes that person's own choice.
router.on('navigate', (event) => {
    const theme = (event.detail.page.props as { auth?: { user?: { theme?: string } | null } }).auth?.user?.theme;
    document.documentElement.dataset.theme = theme === 'light' || theme === 'dark' ? theme : 'system';
});

// Installable app: offline shell only (public/sw.js). Service workers need HTTPS, or localhost in development.
if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
    window.addEventListener('load', () => navigator.serviceWorker.register(url('/sw.js'), { scope: url('/') }).catch(() => undefined));
}
