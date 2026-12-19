import '@fontsource/sora/latin-500.css';
import '@fontsource/sora/latin-700.css';

import { ConfirmDialogHost } from '@/components/confirm-dialog';
import { Toaster } from '@/components/ui/sonner';
import { type FlashMessages, showFlashToast } from '@/lib/flash-toast';
import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { toast } from 'sonner';
import { initializeTheme } from './hooks/use-appearance';
import { setLocalePrefix } from './lib/locale-path';
import { resolvePage } from './lib/resolve-page';

const appName = import.meta.env.VITE_APP_NAME || 'MewCMS';

createInertiaApp({
    // Public pages end their title with the site's title (Admin → Sites)
    title: (title) => {
        const siteTitle = document.documentElement.dataset.siteTitle || appName;

        return title ? `${title} - ${siteTitle}` : siteTitle;
    },
    // The site's theme is fixed for the whole visit: the server sets it on <html>
    resolve: (name) => resolvePage(name, document.documentElement.dataset.siteTheme),
    setup({ el, App, props }) {
        // Links of a page in an extra language keep its prefix ("/en/...")
        setLocalePrefix((props.initialPage.props.site as { prefix?: string } | null)?.prefix);
        const root = createRoot(el);

        root.render(
            <>
                <App {...props} />
                <ConfirmDialogHost />
                <Toaster />
            </>,
        );

        // Show any initial server flash and listen for subsequent Inertia navigations
        showFlashToast(props.initialPage.props.flash as FlashMessages | undefined);
        router.on('success', (event) => {
            showFlashToast(event.detail.page.props.flash as FlashMessages | undefined);
        });
        router.on('error', (event) => {
            const generalError = event.detail.errors?.error;
            if (generalError) {
                toast.error(generalError, { duration: 6000 });
            }
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
