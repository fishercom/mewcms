import { Button } from '@/components/ui/button';
import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { createCustomField } from '@/services/custom-fields';
import { CmsCustomFieldForm } from '@/types/models/cms-custom-field';
import { CmsCustomFieldGroup } from '@/types/models/cms-custom-field-group';
import { CustomField } from '@/types/models/custom-field';
import { Link, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';
import SchemaFields from './partials/fields';

export default function Create() {
    const { groups, templates } = usePage<{ groups: CmsCustomFieldGroup[]; templates: { name: string; value: string }[] }>().props;

    const initial: CmsCustomFieldForm = {
        id: null,
        group_id: groups[0]?.id || 0,
        name: '',
        fields: [] as CustomField[],
        allowed_blocks: null,
        default_blocks: [],
        front_view: '',
        active: false,
    };
    const [data, setData] = useState<CmsCustomFieldForm>(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        createCustomField(data, {
            onSuccess: () => {
                setProcessing(false);
                setData(initial);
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
                <form onSubmit={handleSubmit} className="space-y-6">
                    <SchemaFields data={data} setData={setData} errors={errors} processing={processing} groups={groups} templates={templates} />
                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>{t('Guardar')}</Button>
                        <Link href="/admin/custom-fields">{t('Cancelar')}</Link>
                    </div>
                </form>
            </FormLayout>
        </ModuleLayout>
    );
}
