import { cn } from '@/lib/utils';
import {
    Activity,
    Award,
    Blocks,
    BookOpen,
    Briefcase,
    Calendar,
    CornerUpRight,
    FileBox,
    FileCode,
    FileText,
    Folder,
    GalleryHorizontal,
    Globe,
    Image,
    Inbox,
    Languages,
    LayoutDashboard,
    LayoutGrid,
    ListChecks,
    type LucideIcon,
    type LucideProps,
    MapPin,
    Menu,
    MessageSquare,
    Newspaper,
    Palette,
    PenTool,
    ShieldCheck,
    ShoppingBag,
    SlidersHorizontal,
    Sparkles,
    Star,
    Tags,
    Users,
} from 'lucide-react';
import { dynamicIconImports, type IconName } from 'lucide-react/dynamic';
import { useEffect, useState } from 'react';

/**
 * Built-in admin module and post-type icons bundled statically so navigation
 * menus render synchronously with zero flicker or horizontal layout shift.
 */
const STATIC_ICONS: Record<string, LucideIcon> = {
    activity: Activity,
    award: Award,
    blocks: Blocks,
    'book-open': BookOpen,
    briefcase: Briefcase,
    calendar: Calendar,
    'corner-up-right': CornerUpRight,
    'file-box': FileBox,
    'file-code': FileCode,
    'file-text': FileText,
    folder: Folder,
    'gallery-horizontal': GalleryHorizontal,
    globe: Globe,
    image: Image,
    inbox: Inbox,
    languages: Languages,
    'layout-dashboard': LayoutDashboard,
    'layout-grid': LayoutGrid,
    'list-checks': ListChecks,
    'map-pin': MapPin,
    menu: Menu,
    'message-square': MessageSquare,
    newspaper: Newspaper,
    palette: Palette,
    'pen-tool': PenTool,
    'shield-check': ShieldCheck,
    'shopping-bag': ShoppingBag,
    'sliders-horizontal': SlidersHorizontal,
    sparkles: Sparkles,
    star: Star,
    tags: Tags,
    users: Users,
};

/** Module-level cache so dynamically loaded custom icons render synchronously on future mounts. */
const loadedIcons = new Map<string, LucideIcon>();

interface CachedIconProps extends Omit<LucideProps, 'ref'> {
    name: string;
}

export function CachedIcon({ name, className, ...props }: CachedIconProps) {
    const syncIcon = STATIC_ICONS[name] ?? loadedIcons.get(name) ?? null;
    const [asyncIcon, setAsyncIcon] = useState<LucideIcon | null>(syncIcon);

    useEffect(() => {
        if (syncIcon) {
            setAsyncIcon(() => syncIcon);
            return;
        }

        const importer = dynamicIconImports[name as IconName];
        if (!importer) {
            setAsyncIcon(null);
            return;
        }

        let cancelled = false;
        importer()
            .then((mod) => {
                loadedIcons.set(name, mod.default);
                if (!cancelled) {
                    setAsyncIcon(() => mod.default);
                }
            })
            .catch(() => {
                if (!cancelled) {
                    setAsyncIcon(null);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [name, syncIcon]);

    const Icon = syncIcon ?? asyncIcon;
    if (!Icon) {
        return <span className={cn('inline-block shrink-0', className)} aria-hidden="true" />;
    }

    return <Icon className={cn('shrink-0', className)} {...props} />;
}
