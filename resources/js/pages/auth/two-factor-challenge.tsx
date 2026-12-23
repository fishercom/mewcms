import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { t } from '@/lib/i18n';

export default function TwoFactorChallenge() {
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ code: '', recovery_code: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.login'), { onError: () => reset() });
    };

    const toggle = () => {
        setUseRecovery(!useRecovery);
        clearErrors();
        reset();
    };

    return (
        <AuthLayout
            title={t('Verificación en dos pasos')}
            description={
                useRecovery
                    ? t('Escribe uno de tus códigos de respaldo. Cada código sirve una sola vez.')
                    : t('Escribe el código de 6 dígitos de tu app de autenticación.')
            }
        >
            <Head title={t('Verificación en dos pasos')} />

            <form onSubmit={submit} className="space-y-6">
                {useRecovery ? (
                    <div className="grid gap-2">
                        <Label htmlFor="recovery_code">{t('Código de respaldo')}</Label>
                        <Input
                            id="recovery_code"
                            value={data.recovery_code}
                            onChange={(e) => setData('recovery_code', e.target.value)}
                            placeholder="abcde-12345"
                            autoComplete="one-time-code"
                            autoFocus
                        />
                        <InputError message={errors.recovery_code} />
                    </div>
                ) : (
                    <div className="grid gap-2">
                        <Label htmlFor="code">{t('Código')}</Label>
                        <Input
                            id="code"
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            inputMode="numeric"
                            pattern="[0-9 ]*"
                            maxLength={7}
                            placeholder="123456"
                            autoComplete="one-time-code"
                            className="text-center font-mono text-lg tracking-[0.4em]"
                            autoFocus
                        />
                        <InputError message={errors.code} />
                    </div>
                )}

                <Button className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    {t('Verificar')}
                </Button>

                <div className="text-muted-foreground space-y-2 text-center text-sm">
                    <button type="button" onClick={toggle} className="text-foreground underline underline-offset-4">
                        {useRecovery ? t('Usar el código de la app') : t('¿No tienes tu teléfono? Usa un código de respaldo')}
                    </button>
                    <p>
                        <Link href={route('login')} className="underline underline-offset-4">
                            {t('Volver a iniciar sesión')}
                        </Link>
                    </p>
                </div>
            </form>
        </AuthLayout>
    );
}
