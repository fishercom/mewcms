import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { ProfileForm } from '@/types';
import { AdmModule } from '@/types/models/adm-module';
import { Link, usePage } from '@inertiajs/react';
import { Save, ShieldCheck, X } from 'lucide-react';

/** A module's access: nothing, read only (the list action) or full (list + manage). */
type Level = 'none' | 'list' | 'manage';

const LIST = 'listar';
const MANAGE = 'administrar';

const LEVELS: { value: Level; label: string }[] = [
    { value: 'none', label: 'Sin acceso' },
    { value: 'list', label: 'Ver' },
    { value: 'manage', label: 'Administrar' },
];

export interface SiteOption {
    id: number;
    name: string;
    active?: boolean;
}

interface Props {
    data: ProfileForm;
    setData: (data: ProfileForm) => void;
    errors: Record<string, string>;
    processing: boolean;
    modules: AdmModule[];
    sites: SiteOption[];
}

/** The event ids of a module's list and manage actions (a module may lack one of them). */
function moduleEvents(module: AdmModule): { list?: number; manage?: number } {
    return {
        list: module.events.find((e) => e.action?.alias === LIST)?.id,
        manage: module.events.find((e) => e.action?.alias === MANAGE)?.id,
    };
}

function levelOf(module: AdmModule, permissions: number[]): Level {
    const { list, manage } = moduleEvents(module);
    if (manage !== undefined && permissions.includes(manage)) return 'manage';
    if (list !== undefined && permissions.includes(list)) return 'list';
    return 'none';
}

/** The permissions with the module set to $level: "Administrar" also grants "Ver". */
function withLevel(module: AdmModule, permissions: number[], level: Level): number[] {
    const { list, manage } = moduleEvents(module);
    const others = permissions.filter((id) => id !== list && id !== manage);
    if (level === 'list' && list !== undefined) return [...others, list];
    if (level === 'manage') return [...others, ...[list, manage].filter((id): id is number => id !== undefined)];
    return others;
}

function canSet(module: AdmModule, level: Level): boolean {
    const { list, manage } = moduleEvents(module);
    return level === 'none' || (level === 'list' ? list !== undefined : manage !== undefined);
}

export default function ProfileFormFields({ data, setData, errors, processing, modules, sites }: Props) {
    const { auth } = usePage<{ auth?: { permissions?: { super_admin?: boolean } | null } }>().props;
    const isSuperAdmin = Boolean(auth?.permissions?.super_admin);
    const permissions = data.permissions ?? [];
    const siteIds = data.site_ids ?? [];

    const setLevel = (module: AdmModule, level: Level) => setData({ ...data, permissions: withLevel(module, permissions, level) });

    // Clicking a column header gives every module that level
    const setAll = (level: Level) =>
        setData({ ...data, permissions: modules.reduce((acc, m) => (canSet(m, level) ? withLevel(m, acc, level) : acc), permissions) });

    const toggleSite = (id: number, checked: boolean) =>
        setData({ ...data, site_ids: checked ? [...siteIds.filter((s) => s !== id), id] : siteIds.filter((s) => s !== id) });

    return (
        <div className="grid gap-6">
            <div className="grid gap-2">
                <Label htmlFor="name">{t('Nombre')}</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autoFocus
                    maxLength={255}
                    autoComplete="off"
                    value={data.name}
                    onChange={(e) => setData({ ...data, name: e.target.value })}
                    disabled={processing}
                />
                <InputError message={errors.name} />
            </div>

            <div className="flex flex-wrap items-center gap-x-8 gap-y-3">
                <div className="flex items-center gap-2">
                    <Checkbox id="active" checked={Boolean(data.active)} onCheckedChange={(v) => setData({ ...data, active: v === true })} />
                    <Label htmlFor="active">{t('Perfil activo')}</Label>
                </div>
                {(isSuperAdmin || data.sa) && (
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="sa"
                            checked={Boolean(data.sa)}
                            disabled={!isSuperAdmin}
                            onCheckedChange={(v) => setData({ ...data, sa: v === true })}
                        />
                        <Label htmlFor="sa">{t('Superadministrador (puede hacer todo)')}</Label>
                    </div>
                )}
            </div>

            <div className="grid gap-3">
                <h3 className="text-sm font-medium">{t('Seguridad al iniciar sesión')}</h3>
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="require_two_factor"
                        checked={Boolean(data.require_two_factor)}
                        onCheckedChange={(v) => setData({ ...data, require_two_factor: v === true })}
                        disabled={processing}
                    />
                    <Label htmlFor="require_two_factor">{t('Exigir verificación en dos pasos')}</Label>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Label htmlFor="password_max_age_days">{t('La contraseña caduca cada')}</Label>
                    <Input
                        id="password_max_age_days"
                        type="number"
                        min={1}
                        max={3650}
                        className="w-24"
                        placeholder="—"
                        value={data.password_max_age_days ?? ''}
                        onChange={(e) => setData({ ...data, password_max_age_days: e.target.value === '' ? null : Number(e.target.value) })}
                        disabled={processing}
                    />
                    <span className="text-sm">{t('días')}</span>
                </div>
                <p className="text-muted-foreground text-xs">
                    {t(
                        'Quien no cumpla estas reglas solo podrá entrar a Seguridad o Contraseña hasta resolverlo. Deja los días vacíos para que no caduque.',
                    )}
                </p>
                <InputError message={errors.require_two_factor || errors.password_max_age_days} />
            </div>

            {data.sa ? (
                <div className="border-border bg-muted/40 text-muted-foreground flex items-start gap-3 rounded-md border p-4 text-sm">
                    <ShieldCheck className="text-primary mt-0.5 h-5 w-5 shrink-0" />
                    <p>{t('Un superadministrador puede entrar a todos los módulos y todos los sitios, y gestionar a otros superadministradores.')}</p>
                </div>
            ) : (
                <>
                    <div className="grid gap-2">
                        <h3 className="text-sm font-medium">{t('Permisos')}</h3>
                        <div className="border-border overflow-x-auto rounded-md border">
                            <table className="w-full text-sm">
                                <thead className="bg-table-header text-muted-foreground text-xs">
                                    <tr>
                                        <th scope="col" className="px-4 py-3 text-left font-medium">
                                            {t('Módulo')}
                                        </th>
                                        {LEVELS.map((level) => (
                                            <th key={level.value} scope="col" className="w-28 px-2 py-3 text-center font-medium">
                                                <button
                                                    type="button"
                                                    className="hover:text-foreground rounded px-1 underline-offset-4 hover:underline"
                                                    title={t('Aplicar a todos los módulos')}
                                                    onClick={() => setAll(level.value)}
                                                    disabled={processing}
                                                >
                                                    {t(level.label)}
                                                </button>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-border divide-y">
                                    {modules.map((module) => {
                                        const current = levelOf(module, permissions);
                                        return (
                                            <tr key={module.id} className="hover:bg-muted/30">
                                                <td className="text-foreground px-4 py-2.5">{module.name}</td>
                                                {LEVELS.map((level) => (
                                                    <td key={level.value} className="px-2 py-2.5 text-center">
                                                        <input
                                                            type="radio"
                                                            name={`level-${module.id}`}
                                                            aria-label={`${module.name}: ${t(level.label)}`}
                                                            className="accent-primary h-4 w-4 cursor-pointer align-middle disabled:cursor-not-allowed disabled:opacity-30"
                                                            checked={current === level.value}
                                                            disabled={processing || !canSet(module, level.value)}
                                                            onChange={() => setLevel(module, level.value)}
                                                        />
                                                    </td>
                                                ))}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            {t('«Ver» permite consultar el módulo; «Administrar» además permite crear, editar y eliminar.')}
                        </p>
                        <InputError message={errors.permissions} />
                    </div>

                    {sites.length > 0 && (
                        <div className="grid gap-2">
                            <h3 className="text-sm font-medium">{t('Sitios permitidos')}</h3>
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="all_sites"
                                    checked={Boolean(data.all_sites)}
                                    onCheckedChange={(v) => setData({ ...data, all_sites: v === true })}
                                />
                                <Label htmlFor="all_sites">{t('Todos los sitios (también los que se creen después)')}</Label>
                            </div>
                            {!data.all_sites && (
                                <div className="border-border grid gap-2 rounded-md border p-3 sm:grid-cols-2">
                                    {sites.map((site) => (
                                        <div key={site.id} className="flex items-center gap-2">
                                            <Checkbox
                                                id={`site-${site.id}`}
                                                checked={siteIds.includes(site.id)}
                                                onCheckedChange={(v) => toggleSite(site.id, v === true)}
                                            />
                                            <Label
                                                htmlFor={`site-${site.id}`}
                                                className={site.active === false ? 'text-muted-foreground' : undefined}
                                            >
                                                {site.name}
                                                {site.active === false && <span className="ml-1 text-xs">({t('inactivo')})</span>}
                                            </Label>
                                        </div>
                                    ))}
                                </div>
                            )}
                            <InputError message={errors.site_ids} />
                        </div>
                    )}
                </>
            )}
        </div>
    );
}

/** Cancelar / Guardar at the end of the profile form. */
export function ProfileFormActions({ processing }: { processing: boolean }) {
    return (
        <div className="flex items-center justify-end gap-3">
            <Button variant="outline" asChild>
                <Link href={route('profiles.index')}>
                    <X className="h-4 w-4" />
                    {t('Cancelar')}
                </Link>
            </Button>
            <Button type="submit" disabled={processing}>
                <Save className="h-4 w-4" />
                {t('Guardar')}
            </Button>
        </div>
    );
}
