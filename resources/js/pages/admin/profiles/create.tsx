import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { createProfile } from '@/services/profiles';
import { ProfileForm } from '@/types';
import { AdmModule } from '@/types/models/adm-module';
import { usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';
import ProfileFormFields, { ProfileFormActions, SiteOption } from './partials/fields';

export default function Create() {
    const { modules, sites } = usePage<{ modules: AdmModule[]; sites: SiteOption[] }>().props;

    const item: ProfileForm = {
        id: 0,
        name: '',
        active: true,
        sa: false,
        all_sites: true,
        require_two_factor: false,
        password_max_age_days: null,
        permissions: [],
        site_ids: [],
    };
    const [data, setData] = useState<Required<ProfileForm>>(item);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const createProfileHandler: FormEventHandler = (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        createProfile(data, {
            onSuccess: () => {
                setProcessing(false);
                setData(item);
            },
            onError: (err: Record<string, string>) => {
                setErrors(err);
                setProcessing(false);
            },
        });
    };

    return (
        <ModuleLayout view={t('Crear')}>
            <FormLayout>
                <form onSubmit={createProfileHandler} className="max-w-4xl space-y-6">
                    <ProfileFormFields data={data} setData={setData} errors={errors} processing={processing} modules={modules} sites={sites} />

                    <ProfileFormActions processing={processing} />
                </form>
            </FormLayout>
        </ModuleLayout>
    );
}
