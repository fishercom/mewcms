/**
 * Template Name: Blog Post Detail
 */
import Blocks from '@/components/blocks';
import { MediaImage } from '@/components/media-image';
import { localePath } from '@/lib/locale-path';
import { useTexts } from '@/lib/theme-texts';
import { CmsPage } from '@/types/models/cms-page';
import { Head, Link } from '@inertiajs/react';
import { DisplayTitle, Eyebrow } from '../components/brand';
import VelvetLayout from '../layout';

interface PostProps {
    page: CmsPage;
    navigation: Pick<CmsPage, 'id' | 'title' | 'slug'>[];
}

const BODY_FIELDS = ['body', 'content', 'descripcion'];
const IMAGE_FIELDS = ['image', 'imagen', 'featured_image'];

/** A page laid out like a boutique article */
export default function Post({ page, navigation }: PostProps) {
    const meta = (page.metadata || {}) as Record<string, unknown>;
    const field = (keys: string[]) => keys.map((key) => meta[key]).find((value): value is string => typeof value === 'string' && value !== '');
    const image = page.featured_image || field(IMAGE_FIELDS);
    const html = page.content || field(BODY_FIELDS);
    const { date } = useTexts();
    const published = page.published_at ?? page.created_at?.toString();

    return (
        <VelvetLayout navigation={navigation}>
            <Head title={page.title} />

            <article className="mx-auto max-w-4xl px-5 pt-16 pb-24 sm:px-8 sm:pt-20">
                <header className="space-y-5">
                    {published && <Eyebrow>{date(published)}</Eyebrow>}
                    <DisplayTitle as="h1" text={page.title} className="text-ink text-[2.8rem] sm:text-[4rem]" />
                    {page.excerpt && <p className="text-stone max-w-2xl text-xl leading-relaxed font-light">{page.excerpt}</p>}
                </header>

                {image && (
                    <div className="mt-10 overflow-hidden rounded-[2rem]">
                        <MediaImage
                            src={image}
                            fallbackAlt={page.title}
                            loading="eager"
                            sizes="(max-width: 960px) 100vw, 896px"
                            className="aspect-[16/10] w-full object-cover"
                        />
                    </div>
                )}

                <div className="mt-12">
                    <Blocks blocks={page.blocks} html={html} className="space-y-10" textClassName="velvet-prose prose max-w-none" />
                </div>

                {page.tags?.length ? (
                    <div className="mt-12 flex flex-wrap gap-2 border-t border-[#e2d7c5] pt-6">
                        {page.tags.map((tag) => (
                            <Link
                                key={tag.id}
                                href={localePath(`/tag/${tag.slug}`)}
                                className="text-stone hover:text-forest rounded-full border border-[#e2d7c5] px-3 py-1 text-xs transition-colors"
                            >
                                #{tag.name}
                            </Link>
                        ))}
                    </div>
                ) : null}
            </article>
        </VelvetLayout>
    );
}
