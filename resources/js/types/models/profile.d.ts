export interface Profile {
    id: number;
    name: string;
    active?: boolean;
    sa?: boolean;
    all_sites?: boolean;
    require_two_factor?: boolean;
    password_max_age_days?: number | null;
    permissions?: number[];
    site_ids?: number[];
    sites_count?: number;
    created_at: string;
    updated_at: string;
}
