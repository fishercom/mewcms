import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { updateProfile } from '@/services/profiles';
import { Profile, ProfileForm } from '@/types';
import { AdmModule } from '@/types/models/adm-module';
import { usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';
import ProfileFormFields, { ProfileFormActions, SiteOption } from './partials/fields';

export default function Edit() {
    const { item, modules, sites } = usePage<{ item: Profile; modules: AdmModule[]; sites: SiteOption[] }>().props;
    const [data, setData] = useState<Required<ProfileForm>>({
        id: item.id,
        name: item.name,
        active: item.active ?? false,
        sa: item.sa ?? false,
        all_sites: item.all_sites ?? true,
        require_two_factor: item.require_two_factor ?? false,
        password_max_age_days: item.password_max_age_days ?? null,
        permissions: item.permissions ?? [],
        site_ids: item.site_ids ?? [],
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const updateProfileHandler: FormEventHandler = (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        updateProfile(data.id!, data, {
            onSuccess: () => {
                setProcessing(false);
            },
            onError: (err: Record<string, string>) => {
                setErrors(err);
                setProcessing(false);
            },
        });
    };

    return (
        <ModuleLayout view={t('Editar')}>
            <FormLayout>
                <form onSubmit={updateProfileHandler} className="max-w-4xl space-y-6">
                    <ProfileFormFields data={data} setData={setData} errors={errors} processing={processing} modules={modules} sites={sites} />

                    <ProfileFormActions processing={processing} />
                </form>
            </FormLayout>
        </ModuleLayout>
    );
}
