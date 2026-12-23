export type ProfileForm = {
    id: number;
    name: string;
    active: boolean;
    sa: boolean;
    all_sites: boolean;
    require_two_factor: boolean;
    password_max_age_days: number | null;
    permissions: number[];
    site_ids: number[];
};
