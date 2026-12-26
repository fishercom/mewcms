import type { BlockData } from '@/blocks/types';
import type { CustomField } from './custom-field';

export interface CmsCustomField {
    id: number;
    parent_id?: number | null;
    name: string;
    fields: CustomField[];
    /** Block types offered in the editor; null = all */
    allowed_blocks?: string[] | null;
    /** Starter layout of new pages and posts */
    default_blocks?: BlockData[] | null;
    type?: string | null;
    front_view?: string | null;
    /** Owning site; null = shared by every site */
    site_id?: number | null;
    active: boolean;
    updated_at: Date;
    created_at: Date;
    pages_count?: number;
}

export interface CmsCustomFieldForm {
    id?: number | null;
    parent_id?: number | null;
    name: string;
    fields: CustomField[];
    allowed_blocks?: string[] | null;
    default_blocks?: BlockData[] | null;
    type?: string | null;
    front_view?: string | null;
    active: boolean;
    [key: string]: string | number | boolean | null | undefined | Record<string, unknown> | CustomField[] | string[] | BlockData[];
}
