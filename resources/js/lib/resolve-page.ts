import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

const pages = import.meta.glob('../pages/**/*.tsx');
const themePages = import.meta.glob('../../themes/*/front/**/*.tsx');

export const DEFAULT_THEME = 'default';

/**
 * Admin pages live in resources/js/pages. Public pages ("front/...") come from the
 * site's own theme independently without requiring a specific "default" theme folder.
 */
export function resolvePage(name: string, theme: string = DEFAULT_THEME) {
    if (name.startsWith('front/')) {
        const own = `../../themes/${theme}/${name}.tsx`;
        if (own in themePages) {
            return resolvePageComponent(own, themePages);
        }

        const core = `../pages/${name}.tsx`;
        if (core in pages) {
            return resolvePageComponent(core, pages);
        }

        const anyTheme = Object.keys(themePages).find((path) => path.endsWith(`/${name}.tsx`));
        if (anyTheme) {
            return resolvePageComponent(anyTheme, themePages);
        }

        return resolvePageComponent(own, themePages);
    }

    return resolvePageComponent(`../pages/${name}.tsx`, pages);
}
