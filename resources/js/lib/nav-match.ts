import { type NavGroup, type NavItem } from '@/types';

/**
 * The sidebar entry of the page at `url`: its path matches (the page itself or one below it)
 * and, among those, the one whose query (e.g. "?post_type=productos" of a content type) the
 * page carries in full, so a content type wins over the plain Posts entry.
 */
export function matchNavItem(groups: NavGroup[], url: string): NavItem | null {
    const [currentPath, currentSearch = ''] = url.split('?');
    const currentQuery = new URLSearchParams(currentSearch);
    let best: NavItem | null = null;
    let bestScore = -1;

    for (const group of groups) {
        for (const item of group.items ?? []) {
            const [path, query = ''] = item.url.split('?');
            const fits =
                path === '/admin'
                    ? currentPath === '/admin' || currentPath === '/admin/'
                    : currentPath === path || currentPath.startsWith(path + '/');
            if (!fits) {
                continue;
            }
            const params = Array.from(new URLSearchParams(query).entries());
            if (params.every(([key, value]) => currentQuery.get(key) === value) && params.length > bestScore) {
                best = item;
                bestScore = params.length;
            }
        }
    }

    return best;
}
