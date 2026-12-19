import ContentEditorTools from '@/components/content-editor-tools';
import QuickMediaDrawer from '@/components/quick-media-drawer';
import { Button } from '@/components/ui/button';
import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { createPage } from '@/services/pages';
import { CmsPage, CmsPageForm } from '@/types/models/cms-page';
import { CmsCustomField } from '@/types/models/cms-custom-field';
import { Link, usePage } from '@inertiajs/react';
import { Image as ImageIcon } from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import ArticleFields, { defaultMenuIds, PageMenu, PageTemplate } from './partials/fields';

export default function Create() {
    const {
        schema,
        schemas = [],
        templates = [],
        menus = [],
        parents = [],
        tags,
        lang_id,
    } = usePage<{
        schema?: CmsCustomField;
        lang_id?: number | null;
        schemas?: CmsCustomField[];
        templates?: PageTemplate[];
        menus?: PageMenu[];
        parents?: CmsPage[];
        tags?: import('@/types').CmsTag[];
    }>().props;

    const initial: CmsPageForm = {
        id: null,
        parent_id: null,
        schema_id: schema?.id || null,
        lang_id: lang_id ?? null,
        title: '',
        content: '',
        blocks: [],
        excerpt: '',
        featured_image: '',
        status: 'published',
        published_at: '',
        metadata: {},
        slug: '',
        active: true,
        tag_ids: [],
        menu_ids: defaultMenuIds(menus, null),
        menus_managed: true,
    };
    const [data, setData] = useState<CmsPageForm>(initial);
    const [activeSchema, setActiveSchema] = useState<CmsCustomField | undefined>(schema);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [mediaOpen, setMediaOpen] = useState(false);

    const handleChangeSchema = (schemaId: number) => {
        const found = schemas.find((s) => s.id === schemaId);
        setActiveSchema(found);
    };

    const submitPage = (stay: boolean) => {
        setProcessing(true);
        setErrors({});

        createPage(
            { ...data, stay },
            {
                onSuccess: () => setProcessing(false),
                onError: (err: Record<string, string>) => {
                    setErrors(err);
                    setProcessing(false);
                },
            },
        );
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        submitPage(true);
    };

    return (
        <ModuleLayout view={t('Crear')}>
            <form onSubmit={handleSubmit} className="space-y-6">
                <div className="border-border/60 flex flex-wrap items-center justify-between gap-3 border-b pb-4">
                    <Link
                        href="/admin/pages"
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-semibold transition-colors"
                    >
                        {t('← Volver a Páginas')}
                    </Link>

                    <div className="flex items-center gap-2.5">
                        <Button
                            type="button"
                            variant="outline"
                            className="border-border/70 h-9 gap-1.5 rounded-xl text-xs font-medium shadow-2xs"
                            onClick={() => setMediaOpen(true)}
                        >
                            <ImageIcon className="text-primary h-4 w-4" />
                            <span>{t('Biblioteca de Medios')}</span>
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={() => submitPage(false)}
                            className="border-border/70 h-9 rounded-xl px-4 text-xs font-medium shadow-2xs"
                        >
                            <span>{t('Guardar y volver')}</span>
                        </Button>

                        <Button
                            type="submit"
                            disabled={processing}
                            className="bg-primary text-primary-foreground shadow-primary/25 hover:bg-primary/90 h-9 gap-1.5 rounded-xl px-4 text-xs font-semibold shadow-sm transition-all active:scale-95"
                        >
                            <span>{processing ? t('Guardando...') : t('Guardar')}</span>
                        </Button>
                    </div>
                </div>

                <ContentEditorTools module="pages" id={null} data={data} initialData={initial} onApply={() => undefined} />

                <FormLayout>
                    <ArticleFields
                        data={data}
                        setData={setData}
                        errors={errors}
                        processing={processing}
                        schema={activeSchema}
                        schemas={schemas}
                        templates={templates}
                        menus={menus}
                        parents={parents}
                        tags={tags}
                        onChangeSchema={handleChangeSchema}
                    />
                </FormLayout>

                {/* Sticky publication action bar */}
                <div className="border-border/80 bg-background/90 sticky bottom-4 z-10 flex items-center justify-between rounded-2xl border p-4 shadow-lg backdrop-blur-md">
                    <span className="text-muted-foreground text-xs">
                        {processing ? t('Guardando cambios...') : t('Todos los cambios pendientes')}
                    </span>
                    <div className="flex items-center gap-2.5">
                        <Button variant="outline" type="button" asChild className="border-border/70 h-9 rounded-xl text-xs font-medium">
                            <Link href="/admin/pages">{t('Cancelar')}</Link>
                        </Button>
                        <Button
                            variant="outline"
                            type="button"
                            disabled={processing}
                            onClick={() => submitPage(false)}
                            className="border-border/70 h-9 rounded-xl px-4 text-xs font-medium"
                        >
                            {t('Guardar y volver')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="bg-primary text-primary-foreground shadow-primary/25 hover:bg-primary/90 h-9 rounded-xl px-5 text-xs font-semibold shadow-sm active:scale-95"
                        >
                            {processing ? t('Guardando...') : t('Guardar')}
                        </Button>
                    </div>
                </div>
            </form>
            <QuickMediaDrawer isOpen={mediaOpen} onClose={() => setMediaOpen(false)} />
        </ModuleLayout>
    );
}
