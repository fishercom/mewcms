import ContentEditorTools from '@/components/content-editor-tools';
import { Button } from '@/components/ui/button';
import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { CmsPost, CmsPostType } from '@/types/models/cms-post';
import { CmsCustomField } from '@/types/models/cms-custom-field';
import { CmsTag } from '@/types/models/cms-tag';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PostFields from './partials/fields';

export default function Create() {
    const { item, schema, schemas, authors, tags, cpt, post_type, lang_id } = usePage<{
        item: CmsPost & { tag_ids?: number[] };
        schema: CmsCustomField | null;
        schemas: CmsCustomField[];
        authors: { id: number; name: string; username: string }[];
        tags: CmsTag[];
        cpt: CmsPostType | null;
        post_type: string;
        lang_id: number;
    }>().props;

    const [data, setData] = useState<Partial<CmsPost> & { tag_ids?: number[] }>(item);
    const [activeSchema, setActiveSchema] = useState<CmsCustomField | null>(schema);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const handleChangeSchema = (schemaId: number) => {
        const found = schemas.find((s) => s.id === schemaId) || null;
        setActiveSchema(found);
        setData((prev) => ({
            ...prev,
            schema_id: schemaId || null,
            // Keep existing metadata or reset
            metadata: prev.metadata || {},
        }));
    };

    const submitPost = (stay: boolean) => {
        setProcessing(true);
        setErrors({});

        router.post(
            route('posts.store'),
            {
                ...data,
                post_type,
                lang_id,
                stay,
                // eslint-disable-next-line @typescript-eslint/no-explicit-any
            } as any,
            {
                onSuccess: () => {
                    setProcessing(false);
                },
                onError: (err) => {
                    setErrors(err);
                    setProcessing(false);
                },
            },
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        submitPost(true);
    };

    const singularName = cpt ? cpt.singular_name : t('Entrada');
    const pluralName = cpt ? cpt.name : t('Entradas');
    const backHref = `/admin/posts?post_type=${post_type}&lang_id=${lang_id}`;

    return (
        <ModuleLayout view={t('Crear')}>
            <form onSubmit={handleSubmit} className="space-y-6">
                <div className="border-border/60 flex flex-wrap items-center justify-between gap-3 border-b pb-4">
                    <Link
                        href={backHref}
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-semibold transition-colors"
                    >
                        {`← ${t('Volver a')} ${pluralName}`}
                    </Link>

                    <div className="flex items-center gap-2.5">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={() => submitPost(false)}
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
                    module="posts"
                    id={null}
                    data={data}
                    initialData={item}
                    previewExtra={{ post_type }}
                    onApply={() => undefined}
                />

                <FormLayout>
                    <PostFields
                        data={data}
                        setData={setData}
                        errors={errors}
                        processing={processing}
                        schemas={schemas}
                        authors={authors}
                        tags={tags}
                        schema={activeSchema}
                        onChangeSchema={handleChangeSchema}
                        cptLabelSingular={singularName}
                        postType={post_type}
                    />
                </FormLayout>

                {/* Sticky publication action bar */}
                <div className="border-border/80 bg-background/90 sticky bottom-4 z-10 flex items-center justify-between rounded-2xl border p-4 shadow-lg backdrop-blur-md">
                    <span className="text-muted-foreground text-xs">
                        {processing ? t('Guardando cambios...') : t('Todos los cambios pendientes')}
                    </span>
                    <div className="flex items-center gap-2.5">
                        <Button variant="outline" type="button" asChild className="border-border/70 h-9 rounded-xl text-xs font-medium">
                            <Link href={backHref}>{t('Cancelar')}</Link>
                        </Button>
                        <Button
                            variant="outline"
                            type="button"
                            disabled={processing}
                            onClick={() => submitPost(false)}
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
        </ModuleLayout>
    );
}
