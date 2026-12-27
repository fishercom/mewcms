import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { CmsTheme } from '@/types/models/cms-site';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Download, ImageOff, Loader2, Package, Trash2, UploadCloud } from 'lucide-react';
import { DragEvent, FormEventHandler, useRef, useState } from 'react';

type ThemeCard = CmsTheme & { sites: string[]; dependent_themes: string[] };

interface Props {
    themes: ThemeCard[];
    canDelete: boolean;
    limits: { max_mb: number; extensions: string[] };
    errors: Record<string, string>;
    [key: string]: unknown;
}

export default function Themes() {
    const { themes, canDelete, limits, errors } = usePage<Props>().props;
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [dragging, setDragging] = useState(false);
    const [deletingTheme, setDeletingTheme] = useState<ThemeCard | null>(null);

    const upload = (file: File | undefined) => {
        if (!file) return;
        router.post(
            route('themes.store'),
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setUploading(true),
                onFinish: () => {
                    setUploading(false);
                    if (input.current) input.current.value = '';
                },
            },
        );
    };

    const onDrop = (e: DragEvent) => {
        e.preventDefault();
        setDragging(false);
        upload(e.dataTransfer.files[0]);
    };

    const deleteBlockReason = (theme: ThemeCard): string | undefined => {
        if (themes.length <= 1) {
            return t('Debe quedar al menos un tema instalado.');
        }
        if (theme.sites.length > 0) {
            return t('Hay sitios que usan este tema.');
        }
        if (theme.dependent_themes.length > 0) {
            return t('Otro tema subido depende de este tema como diseño base.');
        }
        return undefined;
    };

    return (
        <ModuleLayout view={t('Temas')}>
            <div className="space-y-6">
                <Link href={route('sites.index')} className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm">
                    <ArrowLeft className="h-4 w-4" />
                    {t('Volver a Sitios')}
                </Link>

                <div
                    onDragOver={(e) => {
                        e.preventDefault();
                        setDragging(true);
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={onDrop}
                    className={cn(
                        'flex flex-col items-center justify-center rounded-xl border-2 border-dashed p-8 text-center transition-colors',
                        dragging ? 'border-primary bg-primary/5' : 'border-border',
                    )}
                >
                    {uploading ? (
                        <Loader2 className="text-primary mb-2 h-8 w-8 animate-spin" />
                    ) : (
                        <UploadCloud className="text-muted-foreground mb-2 h-8 w-8" />
                    )}
                    <p className="text-foreground text-sm font-semibold">{t('Subir un tema (.zip)')}</p>
                    <p className="text-muted-foreground mt-1 max-w-xl text-xs">
                        {t(
                            'Un .zip con theme.json en la raíz, y sus estilos, scripts, imágenes y fuentes. Si ya hay un tema con el mismo nombre, se actualiza. Máximo :max MB.',
                        ).replace(':max', String(limits.max_mb))}
                    </p>
                    <input ref={input} type="file" accept=".zip,application/zip" className="hidden" onChange={(e) => upload(e.target.files?.[0])} />
                    <Button type="button" size="sm" className="mt-4" disabled={uploading} onClick={() => input.current?.click()}>
                        {t('Elegir archivo')}
                    </Button>
                    <InputError className="mt-3" message={errors.file || errors.error} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {themes.map((theme) => {
                        const showDelete = canDelete;
                        const blockReason = deleteBlockReason(theme);

                        return (
                            <div key={theme.slug} className="border-border bg-card overflow-hidden rounded-xl border shadow-xs">
                                <div className="bg-muted aspect-[16/10] w-full overflow-hidden border-b">
                                    {theme.screenshot ? (
                                        <img
                                            src={route('themes.screenshot', theme.slug)}
                                            alt={theme.name}
                                            loading="lazy"
                                            className="h-full w-full object-cover object-top"
                                        />
                                    ) : (
                                        <div className="text-muted-foreground flex h-full w-full flex-col items-center justify-center gap-1 text-xs">
                                            <ImageOff className="h-6 w-6" />
                                            {t('Sin vista previa')}
                                        </div>
                                    )}
                                </div>
                                <div className="space-y-2 p-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-foreground text-sm font-semibold">{theme.name}</span>
                                        {theme.version && <span className="text-muted-foreground text-xs">v{theme.version}</span>}
                                    </div>
                                    {theme.description && <p className="text-muted-foreground line-clamp-2 text-xs">{theme.description}</p>}
                                    <div className="flex flex-wrap gap-1.5 text-xs">
                                        <span className="bg-muted text-muted-foreground inline-flex items-center gap-1 rounded px-1.5 py-0.5 font-medium">
                                            <Package className="h-3 w-3" />
                                            {theme.uploaded ? t('Subido') : t('Incluido en el código')}
                                        </span>
                                        {theme.uploaded && theme.layout && (
                                            <span className="bg-muted text-muted-foreground rounded px-1.5 py-0.5 font-medium">
                                                {t('Páginas de :layout').replace(
                                                    ':layout',
                                                    themes.find((item) => item.slug === theme.layout)?.name || theme.layout,
                                                )}
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        {theme.sites.length > 0
                                            ? t('Lo usan: :sites').replace(':sites', theme.sites.join(', '))
                                            : t('Ningún sitio lo usa')}
                                    </p>
                                    {(theme.uploaded || showDelete) && (
                                        <div className="flex gap-2 pt-1">
                                            {theme.uploaded && (
                                                <a
                                                    href={route('themes.download', theme.slug)}
                                                    className="hover:bg-accent hover:text-accent-foreground border-border inline-flex h-8 items-center gap-1 rounded-md border px-2.5 text-xs font-medium"
                                                >
                                                    <Download className="h-3.5 w-3.5" />
                                                    {t('Descargar')}
                                                </a>
                                            )}
                                            {showDelete && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-destructive hover:bg-destructive/10 hover:text-destructive h-8 gap-1 px-2.5 text-xs"
                                                    disabled={Boolean(blockReason)}
                                                    title={blockReason}
                                                    onClick={() => setDeletingTheme(theme)}
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                    {t('Eliminar')}
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>

            <DeleteThemeDialog theme={deletingTheme} onClose={() => setDeletingTheme(null)} />
        </ModuleLayout>
    );
}

function DeleteThemeDialog({ theme, onClose }: { theme: ThemeCard | null; onClose: () => void }) {
    const form = useForm<{ confirmation: string; password: string }>({
        confirmation: '',
        password: '',
    });

    const handleClose = () => {
        form.clearErrors();
        form.reset();
        onClose();
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!theme) return;

        form.delete(route('themes.destroy', theme.slug), {
            preserveScroll: true,
            onSuccess: () => handleClose(),
        });
    };

    const slugMatches = theme !== null && form.data.confirmation.trim() === theme.slug;

    return (
        <Dialog open={theme !== null} onOpenChange={(open) => !open && handleClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogTitle className="text-destructive flex items-center gap-2">
                    <AlertTriangle className="h-5 w-5 shrink-0" />
                    {theme ? t('Eliminar permanentemente el tema :name', { name: theme.name }) : ''}
                </DialogTitle>
                <DialogDescription asChild>
                    <div className="space-y-3 pt-1 text-sm">
                        <div className="border-destructive/40 bg-destructive/10 text-foreground space-y-2 rounded-lg border p-3.5 text-xs leading-relaxed">
                            <p className="text-destructive font-semibold">{t('Atención: esta acción es permanente y no se puede deshacer.')}</p>
                            {theme && !theme.uploaded ? (
                                <>
                                    <p>
                                        {t(
                                            'Se eliminarán definitivamente todos los archivos del tema en :path (plantillas, estilos, bloques, traducciones y contenido de ejemplo).',
                                            { path: `resources/themes/${theme.slug}` },
                                        )}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {t(
                                            'Como este tema forma parte del código fuente, si despliegas desde Git un futuro despliegue lo volverá a crear salvo que también lo elimines del repositorio y recompiles los assets.',
                                        )}
                                    </p>
                                </>
                            ) : (
                                theme && (
                                    <p>
                                        {t('Se eliminarán definitivamente todos los archivos del tema subido en :path.', {
                                            path: `storage/app/public/themes/${theme.slug}`,
                                        })}
                                    </p>
                                )
                            )}
                        </div>
                    </div>
                </DialogDescription>

                {theme && (
                    <form className="space-y-4" onSubmit={submit}>
                        <div className="grid gap-1.5">
                            <Label htmlFor="delete-theme-confirmation">
                                {t('Escribe :slug para confirmar', { slug: theme.slug })}
                            </Label>
                            <Input
                                id="delete-theme-confirmation"
                                type="text"
                                autoComplete="off"
                                autoFocus
                                placeholder={theme.slug}
                                value={form.data.confirmation}
                                onChange={(e) => form.setData('confirmation', e.target.value)}
                                disabled={form.processing}
                            />
                            <InputError message={form.errors.confirmation} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="delete-theme-password">{t('Contraseña de superadministrador')}</Label>
                            <Input
                                id="delete-theme-password"
                                type="password"
                                autoComplete="current-password"
                                placeholder={t('Password')}
                                value={form.data.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                                disabled={form.processing}
                            />
                            <InputError message={form.errors.password} />
                        </div>

                        <InputError message={(form.errors as Record<string, string>).error} />

                        <DialogFooter className="gap-2 pt-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary" disabled={form.processing}>
                                    {t('Cancelar')}
                                </Button>
                            </DialogClose>
                            <Button type="submit" variant="destructive" disabled={form.processing || !slugMatches || form.data.password === ''}>
                                <Trash2 className="mr-1.5 h-4 w-4" />
                                {t('Eliminar permanentemente')}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
