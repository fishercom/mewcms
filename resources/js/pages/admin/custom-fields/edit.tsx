import { Button } from '@/components/ui/button';
import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { updateCustomField } from '@/services/custom-fields';
import { CmsCustomField, CmsCustomFieldForm } from '@/types/models/cms-custom-field';
import { CmsCustomFieldGroup } from '@/types/models/cms-custom-field-group';
import { Link, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';
import SchemaFields from './partials/fields';

export default function Edit() {
    const { item, groups, templates } = usePage<{ item: CmsCustomField; groups: CmsCustomFieldGroup[]; templates: { name: string; value: string }[] }>().props;

    const initial: CmsCustomFieldForm = {
        id: item.id,
        group_id: item.group_id,
        name: item.name,
        fields: item.fields,
        allowed_blocks: item.allowed_blocks ?? null,
        default_blocks: item.default_blocks ?? [],
        front_view: item.front_view || '',
        active: Boolean(item.active),
    };
    const [data, setData] = useState<CmsCustomFieldForm>(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        updateCustomField(data.id!, data, {
            onSuccess: () => setProcessing(false),
            onError: (err: Record<string, string>) => {
                setErrors(err);
                setProcessing(false);
            },
        });
    };

    return (
        <ModuleLayout view={t('Editar')}>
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
