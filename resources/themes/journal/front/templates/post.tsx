/**
 * Template Name: Blog Post Detail
 */
import Blocks from '@/components/blocks';
import { MediaImage } from '@/components/media-image';
import { localePath } from '@/lib/locale-path';
import { useTexts } from '@/lib/theme-texts';
import { CmsPage } from '@/types/models/cms-page';
import { Head, Link } from '@inertiajs/react';
import JournalLayout from '../layout';

interface PostProps {
    page: CmsPage;
}

const BODY_FIELDS = ['body', 'content', 'descripcion'];
const IMAGE_FIELDS = ['image', 'imagen', 'featured_image'];

/** A page laid out like a journal article */
export default function Post({ page }: PostProps) {
    const meta = (page.metadata || {}) as Record<string, unknown>;
    const field = (keys: string[]) => keys.map((key) => meta[key]).find((value): value is string => typeof value === 'string' && value !== '');
    const image = page.featured_image || field(IMAGE_FIELDS);
    const html = page.content || field(BODY_FIELDS);
    const { date } = useTexts();
    const published = page.published_at ?? page.created_at?.toString();

    return (
        <JournalLayout>
            <Head title={page.title} />

            <article className="mx-auto max-w-3xl px-5 pt-16 pb-20 sm:px-8 sm:pt-20">
                <header className="text-center">
                    {published && (
                        <p className="text-terracotta text-[0.72rem] font-semibold tracking-[0.3em] uppercase">{date(published)}</p>
                    )}
                    <h1 className="text-ink mt-4 text-[2.6rem] leading-[1.08] sm:text-[3.4rem]">{page.title}</h1>
                    {page.excerpt && (
                        <p className="font-read text-graphite mx-auto mt-6 max-w-2xl text-[1.25rem] leading-relaxed italic">{page.excerpt}</p>
                    )}
                </header>

                {image && (
                    <div className="mt-10">
                        <MediaImage
                            src={image}
                            fallbackAlt={page.title}
                            loading="eager"
                            sizes="(max-width: 900px) 100vw, 768px"
                            className="aspect-[16/10] w-full rounded-[2rem] object-cover"
                        />
                    </div>
                )}

                <div className="mt-12">
                    <Blocks blocks={page.blocks} html={html} className="space-y-8" textClassName="journal-prose prose max-w-none" />
                </div>

                {page.tags?.length ? (
                    <div className="border-line mt-12 flex flex-wrap gap-2 border-t pt-6">
                        {page.tags.map((tag) => (
                            <Link
                                key={tag.id}
                                href={localePath(`/tag/${tag.slug}`)}
                                className="border-line text-graphite hover:text-ink rounded-full border px-3 py-1 text-xs transition-colors"
                            >
                                #{tag.name}
                            </Link>
                        ))}
                    </div>
                ) : null}
            </article>
        </JournalLayout>
    );
}
