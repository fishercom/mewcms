import { blocksFromContent } from '@/blocks/types';
import ContentEditorTools, { RevisionData } from '@/components/content-editor-tools';
import ContentTranslations, { ContentTranslation } from '@/components/content-translations';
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
        schemas,
        authors,
        tags,
        cpt,
        post_type,
        lang_id,
        autosave,
        translations = [],
    } = usePage<{
        item: CmsPost & { tag_ids?: number[] };
        schema: CmsCustomField | null;
        schemas: CmsCustomField[];
        authors: { id: number; name: string; username: string }[];
        tags: CmsTag[];
        cpt: CmsPostType | null;
        post_type: string;
        lang_id: number;
        autosave?: (RevisionData & { updated_at?: string }) | null;
        translations?: ContentTranslation[];
    }>().props;

    const [initial, setInitial] = useState<Partial<CmsPost> & { tag_ids?: number[] }>({
        id: item.id,
        user_id: item.user_id,
        lang_id: item.lang_id,
        schema_id: item.schema_id,
        title: item.title,
        slug: item.slug,
        content: item.content,
        blocks: item.blocks ?? blocksFromContent(item.content),
        excerpt: item.excerpt,
        featured_image: item.featured_image,
        metadata: item.metadata || {},
        status: item.status,
        published_at: item.published_at,
        active: item.active,
        tag_ids: item.tag_ids || [],
    });
    const [data, setData] = useState(initial);
    const [activeSchema, setActiveSchema] = useState<CmsCustomField | null>(schema);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const handleChangeSchema = (schemaId: number) => {
        const found = schemas.find((s) => s.id === schemaId) || null;
        setActiveSchema(found);
        setData((prev) => ({
            ...prev,
            schema_id: schemaId || null,
        }));
    };

    const submitPost = (stay: boolean) => {
        setProcessing(true);
        setErrors({});

        router.put(
            route('posts.update', item.id),
            {
                ...data,
                post_type,
                lang_id,
                stay,
                // eslint-disable-next-line @typescript-eslint/no-explicit-any
            } as any,
            {
                preserveScroll: stay,
                onSuccess: () => {
                    setProcessing(false);
                    if (stay) {
                        setInitial(data);
                    }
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

    return (
        <ModuleLayout view={t('Editar')}>
            <FormLayout>
                <form onSubmit={handleSubmit} className="space-y-6">
                    <ContentTranslations module="posts" translations={translations} editUrl={(id) => route('posts.edit', { post: id, post_type })} />
                    <ContentEditorTools
                        module="posts"
                        id={item.id}
                        data={data}
                        initialData={initial}
                        autosave={autosave}
                        previewExtra={{ post_type }}
                        onApply={(revision: RevisionData) =>
                            setData((prev) => ({
                                ...prev,
                                title: revision.title ?? prev.title,
                                content: revision.content ?? '',
                                blocks: revision.blocks ?? blocksFromContent(revision.content),
                                excerpt: revision.excerpt ?? '',
                                metadata: (revision.metadata ?? prev.metadata) as typeof prev.metadata,
                                status: (revision.status as CmsPost['status'] | null) ?? prev.status,
                                published_at: revision.published_at ?? prev.published_at,
                                tag_ids: revision.tag_ids ?? prev.tag_ids,
                            }))
                        }
                    />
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

                    <div className="border-border flex flex-wrap items-center gap-3 border-t pt-4">
                        <Button type="submit" disabled={processing} className="bg-primary text-primary-foreground hover:bg-primary/90">
                            {processing ? t('Guardando...') : t('Guardar')}
                        </Button>
                        <Button type="button" variant="outline" disabled={processing} onClick={() => submitPost(false)}>
                            {t('Guardar y volver')}
                        </Button>
                        <Link
                            href={`/admin/posts?post_type=${post_type}&lang_id=${lang_id}`}
                            className="text-muted-foreground hover:text-foreground text-sm font-medium"
                        >
                            {t('Cancelar')}
                        </Link>
                    </div>
                </form>
            </FormLayout>
        </ModuleLayout>
    );
}
