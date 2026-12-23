export interface Profile {
    id: number;
    name: string;
    active?: boolean;
    sa?: boolean;
    all_sites?: boolean;
    permissions?: number[];
    site_ids?: number[];
    sites_count?: number;
    created_at: string;
    updated_at: string;
}
