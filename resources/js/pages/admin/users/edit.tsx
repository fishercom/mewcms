import { confirmDialog } from '@/components/confirm-dialog';
import FormLayout from '@/layouts/module/Form';
import ModuleLayout from '@/layouts/module/layout';
import { Link, router, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { updateUser } from '@/services/users';
import { Profile } from '@/types/models/profile';
import { User } from '@/types/models/user';
import UserFormFields, { UserForm } from './partials/fields';

export default function Edit() {
    const { item, profiles } = usePage<{ item: User; profiles: Profile[] }>().props;

    const [data, setData] = useState<UserForm>({
        id: item.id,
        username: item.username || '',
        email: item.email,
        name: item.name,
        lastname: item.lastname || '',
        profile_id: item.profile_id || 0,
        metadata: item.metadata || {},
        active: Boolean(item.active),
        default: Boolean(item.default),
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const updateUserHandler: FormEventHandler = (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        updateUser(item.id!, data, {
            onSuccess: () => {
                setProcessing(false);
            },
            onError: (err: Record<string, string>) => {
                setErrors(err);
                setProcessing(false);
            },
        });
    };

    const resetTwoFactor = async () => {
        const confirmed = await confirmDialog({
            tone: 'warning',
            title: t('¿Desactivar la verificación en dos pasos?'),
            description: t('Úsalo si perdió su teléfono y sus códigos de respaldo. Podrá entrar solo con su contraseña y volver a activarla.'),
            confirmLabel: t('Desactivar'),
        });
        if (confirmed) {
            router.delete(route('users.two-factor', item.id), { preserveScroll: true });
        }
    };

    return (
        <ModuleLayout view={t('Editar')}>
            <FormLayout>
                <form onSubmit={updateUserHandler} className="space-y-6">
                    <UserFormFields data={data} setData={setData} errors={errors} processing={processing} profiles={profiles} />

                    {item.two_factor_confirmed_at && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4">
                            <p className="flex items-center gap-2 text-sm">
                                <ShieldCheck className="text-success size-5" />
                                {t('Este usuario tiene activada la verificación en dos pasos.')}
                            </p>
                            <Button type="button" variant="outline" size="sm" onClick={resetTwoFactor}>
                                {t('Desactivar verificación en dos pasos')}
                            </Button>
                        </div>
                    )}

                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>{t('Guardar')}</Button>
                        <Link href="/admin/users">{t('Cancelar')}</Link>
                    </div>
                </form>
            </FormLayout>
        </ModuleLayout>
    );
}
