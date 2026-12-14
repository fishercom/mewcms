export interface CmsFormOptionSetting {
    image?: string | null;
    recipients?: string | null;
}

export interface CmsFormField {
    id?: number;
    form_id?: number;
    name: string;
    alias: string;
    type: 'text' | 'email' | 'tel' | 'textarea' | 'select' | 'checkbox' | 'radio';
    options?: string[] | null;
    /** Per option, in order: an image and recipients that replace the form's default ones (admin only) */
    option_settings?: (CmsFormOptionSetting | null)[] | null;
    /** Per option, in order: its image (public form config) */
    option_images?: (string | null)[];
    active: boolean;
    created_at?: string;
    updated_at?: string;
}

export interface CmsForm {
    id: number;
    name: string;
    alias: string;
    info?: string | null;
    /** Default recipient emails (admin only) */
    recipients?: string | null;
    color?: string | null;
    active: boolean;
    fields_count?: number;
    fields?: CmsFormField[];
    created_at?: string;
    updated_at?: string;
}
