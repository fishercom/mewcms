import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { Link, router, usePage } from '@inertiajs/react';
import { Download, Languages, Upload } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

import { confirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { updateSite } from '@/services/sites';
import { CmsSite, CmsSiteForm, CmsSiteLang, CmsTheme } from '@/types/models/cms-site';
import SiteFormFields from './partials/fields';

export default function Edit() {
    const { item, langs, themes, offerThemeContent, hasContent, importReport, auth } = usePage<{
        item: CmsSite;
        hasContent: boolean;
        importReport: { steps: { name: string; created: number; skipped: number }[]; errors: string[] } | null;
        langs: CmsSiteLang[];
        themes: CmsTheme[];
        offerThemeContent: { theme: string; hasContent: boolean } | null;
        auth?: { permissions?: { super_admin?: boolean } | null };
    }>().props;
    const isSuperAdmin = Boolean(auth?.permissions?.super_admin);
    const [importing, setImporting] = useState(false);
    const importSite = (file: File | undefined) => {
        if (!file) return;
        router.post(
            route('sites.import', item.id),
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setImporting(true),
                onFinish: () => setImporting(false),
            },
        );
    };

    // Once, right after the site was created or changed theme: load the theme's example content?
    useEffect(() => {
        if (!offerThemeContent) return;
        const { theme, hasContent } = offerThemeContent;
        void confirmDialog(
            hasContent
                ? {
                      tone: 'warning',
                      title: t('¿Reemplazar el contenido del sitio por el de ejemplo de «:theme»?', { theme }),
                      description: t(
                          'Se borran las páginas, entradas, menús, formularios y sliders del sitio y se cargan los del tema. No se puede deshacer.',
                      ),
                      confirmLabel: t('Reemplazar contenido'),
                      cancelLabel: t('Mantener mi contenido'),
                  }
                : {
                      tone: 'info',
                      title: t('¿Cargar el contenido de ejemplo de «:theme»?', { theme }),
                      description: t(
                          'Se añaden al sitio las páginas, entradas, menús y formularios de ejemplo que trae el tema. Solo se ofrece ahora, al elegir el tema.',
                      ),
                      confirmLabel: t('Cargar contenido'),
                      cancelLabel: t('No, gracias'),
                  },
        ).then((confirmed) => {
            if (confirmed) router.post(route('sites.theme-content', item.id), { replace: hasContent });
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const [data, setData] = useState<CmsSiteForm>({
        id: item.id,
        name: item.name,
        site_url: item.site_url || '',
        domains: (item.domains || []).join('\n'),
        theme: item.theme || 'default',
        lang_id: item.lang_id ? item.lang_id.toString() : '',
        lang_ids: item.lang_ids ?? [],
        currency: item.currency ?? 'USD',
        title: item.title || '',
        description: item.description || '',
        favicon: item.favicon || '',
        head_scripts: item.head_scripts || '',
        body_scripts: item.body_scripts || '',
        default: Boolean(item.default),
        active: Boolean(item.active),
    });
    // Extra languages already saved: each can be prepared from the main language
    const savedLangs = langs.filter((lang) => (item.lang_ids ?? []).includes(lang.id) && lang.id !== item.lang_id);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const updateSiteHandler: FormEventHandler = (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        updateSite(data.id!, data, {
            onSuccess: () => {
                setProcessing(false);
            },
            onError: (err: Record<string, string>) => {
                setErrors(err);
                setProcessing(false);
            },
        });
    };

    return (
        <ModuleLayout view={t('Editar')}>
            <FormLayout>
                <form onSubmit={updateSiteHandler} className="space-y-6">
                    <SiteFormFields data={data} setData={setData} errors={errors} processing={processing} langs={langs} themes={themes} />

                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>{t('Guardar')}</Button>
                        <Link href="/admin/sites">{t('Cancelar')}</Link>
                    </div>
                </form>

                {savedLangs.length > 0 && (
                    <div className="border-border mt-8 space-y-2 border-t pt-6">
                        <h3 className="text-foreground text-sm font-semibold">{t('Versiones en otros idiomas')}</h3>
                        <p className="text-muted-foreground text-xs">
                            {t('Copia las páginas, los posts y los menús que falten en un idioma, traducidos con IA si quieres.')}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {savedLangs.map((lang) => (
                                <Button key={lang.id} variant="outline" size="sm" className="gap-1.5" asChild>
                                    <Link href={route('sites.languages.show', [item.id, lang.id])}>
                                        <Languages className="h-3.5 w-3.5" />
                                        {t('Preparar versión en :lang', { lang: lang.name })}
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    </div>
                )}

                {isSuperAdmin && (!hasContent || importReport) && (
                    <div className="border-border mt-8 space-y-2 border-t pt-6">
                        <h3 className="text-foreground text-sm font-semibold">{t('Importar sitio desde .zip')}</h3>
                        <p className="text-muted-foreground text-xs">
                            {t(
                                'Solo en un sitio nuevo y vacío: trae un sitio completo desde el .zip de «Exportar sitio» de MewCMS o MewCMS .NET, con su tema, idiomas, medios, páginas, entradas, menús, formularios y leads, sliders, redirecciones, traducciones y usuarios (llegan inactivos). Cuando el sitio ya tiene contenido, esta opción desaparece.',
                            )}
                        </p>
                        {!hasContent && (
                            <Button variant="outline" size="sm" className="gap-1.5" disabled={importing} asChild>
                                <label>
                                    <Upload className="h-3.5 w-3.5" />
                                    {importing ? t('Importando…') : t('Elegir archivo .zip')}
                                    <input
                                        type="file"
                                        accept=".zip,application/zip"
                                        className="hidden"
                                        disabled={importing}
                                        onChange={(e) => importSite(e.target.files?.[0])}
                                    />
                                </label>
                            </Button>
                        )}
                        {importReport && (
                            <ul className="text-foreground text-xs">
                                {importReport.steps.map((s) => (
                                    <li key={s.name}>
                                        {t(':name: :created creados, :skipped omitidos', {
                                            name: s.name,
                                            created: String(s.created),
                                            skipped: String(s.skipped),
                                        })}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {importReport && importReport.errors.length > 0 && (
                            <ul className="bg-warning-soft text-foreground space-y-0.5 rounded-md p-3 text-xs">
                                {importReport.errors.map((e) => (
                                    <li key={e}>{e}</li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}

                {isSuperAdmin && (
                    <div className="border-border mt-8 space-y-2 border-t pt-6">
                        <h3 className="text-foreground text-sm font-semibold">{t('Exportar sitio')}</h3>
                        <p className="text-muted-foreground text-xs">
                            {t(
                                'Descarga el sitio completo en un .zip (páginas, entradas, menús, formularios y leads, sliders, medios, usuarios, ajustes y su tema) para llevarlo a otra instalación de MewCMS o MewCMS .NET con «Importar sitio desde .zip».',
                            )}
                        </p>
                        <Button variant="outline" size="sm" className="gap-1.5" asChild>
                            <a href={route('sites.export', item.id)} download>
                                <Download className="h-3.5 w-3.5" />
                                {t('Exportar sitio')}
                            </a>
                        </Button>
                    </div>
                )}
            </FormLayout>
        </ModuleLayout>
    );
}
