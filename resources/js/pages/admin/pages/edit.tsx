import { blocksFromContent } from '@/blocks/types';
import ContentEditorTools, { RevisionData } from '@/components/content-editor-tools';
import ContentTranslations, { ContentTranslation } from '@/components/content-translations';
import QuickMediaDrawer from '@/components/quick-media-drawer';
import { Button } from '@/components/ui/button';
import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { updatePage } from '@/services/pages';
import { CmsPage, CmsPageForm, FormDataConvertible } from '@/types/models/cms-page';
import { CmsCustomField } from '@/types/models/cms-custom-field';
import { Link, usePage } from '@inertiajs/react';
import { Image as ImageIcon } from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import ArticleFields, { PageMenu, PageTemplate } from './partials/fields';

/**
 * Moving to the item's version in another language opens the same page component: a key
 * per item starts its form afresh instead of keeping the previous item's fields.
 */
export default function Edit() {
    const { item } = usePage<{ item: { id: number } }>().props;

    return <EditForm key={item.id} />;
}

function EditForm() {
    const {
        item,
        schema,
        schemas = [],
        templates = [],
        menus = [],
        menuIds = [],
        parents = [],
        tags,
        autosave,
        translations = [],
    } = usePage<{
        item: CmsPage;
        schema?: CmsCustomField;
        schemas?: CmsCustomField[];
        templates?: PageTemplate[];
        menus?: PageMenu[];
        menuIds?: number[];
        parents?: CmsPage[];
        tags?: import('@/types').CmsTag[];
        autosave?: (RevisionData & { updated_at?: string }) | null;
        translations?: ContentTranslation[];
    }>().props;

    const initial: CmsPageForm = {
        id: item.id,
        parent_id: item.parent_id,
        schema_id: item.schema_id,
        lang_id: item.lang_id,
        title: item.title,
        content: item.content || '',
        blocks: item.blocks ?? blocksFromContent(item.content),
        excerpt: item.excerpt || '',
        featured_image: item.featured_image || '',
        status: item.status || 'published',
        published_at: item.published_at ?? '',
        metadata: item.metadata as { [key: string]: FormDataConvertible },
        slug: item.slug,
        active: item.active,
        tag_ids: item.tags?.map((t) => t.id) || [],
        menu_ids: menuIds,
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

        updatePage(
            data.id!,
            { ...data, stay },
            {
                preserveScroll: stay,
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
        <ModuleLayout view={t('Editar')}>
            <form onSubmit={handleSubmit} className="space-y-6">
                <div className="border-border/60 flex flex-wrap items-center justify-between gap-3 border-b pb-4">
                    <Link
                        href="/admin/pages"
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-semibold transition-colors"
                    >
                        {t('← Volver a Páginas')}
                    </Link>

                    <ContentTranslations module="pages" translations={translations} editUrl={(id) => route('pages.edit', id)} />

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

                <ContentEditorTools
                    module="pages"
                    id={item.id}
                    data={data}
                    initialData={initial}
                    autosave={autosave}
                    onApply={(revision: RevisionData) =>
                        setData((prev) => ({
                            ...prev,
                            title: revision.title ?? prev.title,
                            content: revision.content ?? '',
                            blocks: revision.blocks ?? blocksFromContent(revision.content),
                            excerpt: revision.excerpt ?? '',
                            metadata: (revision.metadata ?? prev.metadata) as typeof prev.metadata,
                            status: revision.status ?? prev.status ?? 'published',
                            published_at: revision.published_at ?? '',
                            tag_ids: revision.tag_ids ?? prev.tag_ids ?? [],
                        }))
                    }
                />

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
                        {processing ? t('Actualizando página...') : `Editando: ${data.title || t('Sin título')}`}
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
