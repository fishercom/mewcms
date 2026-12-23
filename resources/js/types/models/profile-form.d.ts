export type ProfileForm = {
    id: number;
    name: string;
    active: boolean;
    sa: boolean;
    all_sites: boolean;
    permissions: number[];
    site_ids: number[];
};
