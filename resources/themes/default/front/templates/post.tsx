/**
 * Template Name: Blog Post Detail
 */
import { CmsPage } from '@/types/models/cms-page';
import { Head } from '@inertiajs/react';
import ArticleView from '../components/article-view';
import FrontLayout from '../layout';

interface PostProps {
    page: CmsPage;
    navigation: Pick<CmsPage, 'id' | 'title' | 'slug'>[];
}

/** Older field groups kept the text and the picture in custom fields with these names */
const BODY_FIELDS = ['body', 'content', 'descripcion'];
const IMAGE_FIELDS = ['image', 'imagen', 'featured_image'];

/** A page laid out like a blog post */
export default function Post({ page, navigation }: PostProps) {
    const meta = (page.metadata || {}) as Record<string, unknown>;
    const field = (keys: string[]) => keys.map((key) => meta[key]).find((value): value is string => typeof value === 'string' && value !== '');
    const legacyBody = field(BODY_FIELDS);

    const details = Object.entries(meta).filter(
        ([key, value]) => ![...BODY_FIELDS, ...IMAGE_FIELDS, '_id'].includes(key) && !key.startsWith('seo_') && value !== null && value !== '',
    );

    return (
        <FrontLayout navigation={navigation}>
            <Head title={page.title} />
            <ArticleView
                title={page.title}
                excerpt={page.excerpt}
                image={page.featured_image || field(IMAGE_FIELDS)}
                date={page.published_at ?? page.created_at?.toString()}
                blocks={page.blocks?.length ? page.blocks : null}
                html={page.content || legacyBody}
                tags={page.tags ?? []}
                details={details}
            />
        </FrontLayout>
    );
}
