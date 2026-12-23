import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { generateBreadcrumb } from '@/lib/breadcrumbs';
import { getLocale, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { format, formatDistanceToNow } from 'date-fns';
import { enUS, es } from 'date-fns/locale';
import { CheckCircle2, Copy, Download, Monitor, ShieldCheck, Smartphone, XCircle } from 'lucide-react';
import { FormEventHandler, ReactElement, useRef, useState } from 'react';

interface SessionItem {
    id: string;
    current: boolean;
    ip_address: string | null;
    device: string;
    last_active_at: string;
}

interface LoginItem {
    id: number;
    successful: boolean;
    failure: 'password' | 'two_factor' | null;
    ip_address: string | null;
    device: string;
    created_at: string | null;
}

interface TwoFactorState {
    enabled: boolean;
    required: boolean;
    confirmedAt: string | null;
    recoveryCodesLeft: number;
    recoveryCodes: string[] | null;
    setup: { qrCode: string; secret: string } | null;
}

interface Props {
    twoFactor: TwoFactorState;
    sessions: SessionItem[];
    sessionsListable: boolean;
    logins: LoginItem[];
}

const breadcrumbs: BreadcrumbItem[] = generateBreadcrumb(t('Seguridad'), '', route('security.edit'));

const dateLocale = () => (getLocale() === 'en' ? enUS : es);
const ago = (iso: string) => formatDistanceToNow(new Date(iso), { addSuffix: true, locale: dateLocale() });
const when = (iso: string) => format(new Date(iso), getLocale() === 'en' ? 'MMM d, yyyy HH:mm' : 'd MMM yyyy, HH:mm', { locale: dateLocale() });

export default function Security({ twoFactor, sessions, sessionsListable, logins }: Props) {
    const others = sessions.filter((session) => !session.current).length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Seguridad')} />

            <SettingsLayout>
                <div className="space-y-10">
                    <TwoFactorSection state={twoFactor} />

                    <section className="space-y-6">
                        <HeadingSmall
                            title={t('Sesiones abiertas')}
                            description={t('Los navegadores donde tu cuenta tiene una sesión iniciada en el panel.')}
                        />

                        {sessionsListable ? (
                            <ul className="divide-border divide-y rounded-lg border">
                                {sessions.map((session) => (
                                    <li key={session.id} className="flex items-center gap-3 px-4 py-3">
                                        {/iPhone|iPad|Android/.test(session.device) ? (
                                            <Smartphone className="text-muted-foreground size-5 shrink-0" />
                                        ) : (
                                            <Monitor className="text-muted-foreground size-5 shrink-0" />
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium">
                                                {session.device}
                                                {session.current && (
                                                    <Badge variant="secondary" className="ml-2 align-middle">
                                                        {t('Este dispositivo')}
                                                    </Badge>
                                                )}
                                            </p>
                                            <p className="text-muted-foreground text-xs">
                                                {session.ip_address ?? t('IP desconocida')} ·{' '}
                                                {session.current
                                                    ? t('Activa ahora')
                                                    : t('Última actividad :when', { when: ago(session.last_active_at) })}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                {t('Las sesiones solo se pueden ver y cerrar cuando se guardan en la base de datos (SESSION_DRIVER=database).')}
                            </p>
                        )}

                        <CloseOtherSessions disabled={!sessionsListable || others === 0} />
                    </section>

                    <section className="space-y-6">
                        <HeadingSmall
                            title={t('Últimos inicios de sesión')}
                            description={t('Los intentos recientes de entrar con tu cuenta, correctos o fallidos.')}
                        />

                        {logins.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('Todavía no hay inicios de sesión registrados.')}</p>
                        ) : (
                            <ul className="divide-border divide-y rounded-lg border">
                                {logins.map((login) => (
                                    <li key={login.id} className="flex items-center gap-3 px-4 py-3">
                                        {login.successful ? (
                                            <CheckCircle2 className="text-success size-5 shrink-0" />
                                        ) : (
                                            <XCircle className="text-destructive size-5 shrink-0" />
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium">
                                                {login.successful
                                                    ? t('Inicio de sesión correcto')
                                                    : login.failure === 'two_factor'
                                                      ? t('Código de verificación incorrecto')
                                                      : t('Contraseña incorrecta')}
                                            </p>
                                            <p className="text-muted-foreground text-xs">
                                                {login.device} · {login.ip_address ?? t('IP desconocida')}
                                            </p>
                                        </div>
                                        {login.created_at && (
                                            <time className="text-muted-foreground shrink-0 text-xs" dateTime={login.created_at}>
                                                {when(login.created_at)}
                                            </time>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="text-muted-foreground text-xs">
                            {t('¿No reconoces un inicio de sesión? Cambia tu contraseña y cierra las demás sesiones.')}
                        </p>
                    </section>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}

function CloseOtherSessions({ disabled }: { disabled: boolean }) {
    return (
        <PasswordDialog
            trigger={
                <Button variant="outline" disabled={disabled}>
                    {t('Cerrar las demás sesiones')}
                </Button>
            }
            title={t('Cerrar las demás sesiones')}
            description={t(
                'Se cerrará tu sesión en todos los demás navegadores y dispositivos. Esta sesión sigue abierta. Escribe tu contraseña para confirmar.',
            )}
            confirmLabel={t('Cerrar las demás sesiones')}
            method="delete"
            url={route('security.sessions.destroy')}
        />
    );
}

function TwoFactorSection({ state }: { state: TwoFactorState }) {
    const confirmForm = useForm({ code: '' });

    const confirm: FormEventHandler = (e) => {
        e.preventDefault();
        confirmForm.post(route('two-factor.confirm'), { preserveScroll: true, onError: () => confirmForm.reset() });
    };

    return (
        <section className="space-y-6">
            <HeadingSmall
                title={t('Verificación en dos pasos')}
                description={t(
                    'Además de tu contraseña, pide un código de una app de autenticación (Google Authenticator, Microsoft Authenticator, 1Password...).',
                )}
            />

            {state.required && !state.enabled && (
                <p className="border-warning/40 bg-warning/10 rounded-lg border p-4 text-sm">
                    {t('Tu perfil exige la verificación en dos pasos. Actívala para seguir usando el panel.')}
                </p>
            )}

            {state.recoveryCodes && <RecoveryCodes codes={state.recoveryCodes} />}

            {state.enabled ? (
                <div className="space-y-4">
                    <p className="flex items-center gap-2 text-sm">
                        <ShieldCheck className="text-success size-5" />
                        <span className="font-medium">{t('Activada')}</span>
                        {state.confirmedAt && <span className="text-muted-foreground">· {t('desde :when', { when: when(state.confirmedAt) })}</span>}
                    </p>
                    {state.required && (
                        <p className="text-muted-foreground text-sm">
                            {t('Tu perfil exige la verificación en dos pasos, así que no se puede desactivar.')}
                        </p>
                    )}
                    <p className={state.recoveryCodesLeft <= 2 ? 'text-warning text-sm' : 'text-muted-foreground text-sm'}>
                        {t('Te quedan :count códigos de respaldo.', { count: state.recoveryCodesLeft })}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <PasswordDialog
                            trigger={<Button variant="outline">{t('Generar nuevos códigos de respaldo')}</Button>}
                            title={t('Generar nuevos códigos de respaldo')}
                            description={t('Los códigos anteriores dejarán de servir. Escribe tu contraseña para continuar.')}
                            confirmLabel={t('Generar códigos')}
                            method="post"
                            url={route('two-factor.recovery-codes')}
                        />
                        {!state.required && (
                            <PasswordDialog
                                trigger={<Button variant="destructive">{t('Desactivar')}</Button>}
                                title={t('Desactivar la verificación en dos pasos')}
                                description={t('Tu cuenta volverá a quedar protegida solo con la contraseña. Escribe tu contraseña para confirmar.')}
                                confirmLabel={t('Desactivar')}
                                destructive
                                method="delete"
                                url={route('two-factor.disable')}
                            />
                        )}
                    </div>
                </div>
            ) : state.setup ? (
                <div className="space-y-5 rounded-lg border p-5">
                    <ol className="text-muted-foreground list-decimal space-y-1 pl-5 text-sm">
                        <li>{t('Abre tu app de autenticación y escanea este código QR.')}</li>
                        <li>{t('Escribe el código de 6 dígitos que muestra la app.')}</li>
                    </ol>
                    <div className="flex flex-col gap-5 sm:flex-row sm:items-center">
                        <div
                            className="w-fit shrink-0 rounded-md bg-white p-3 [&_svg]:size-44"
                            dangerouslySetInnerHTML={{ __html: state.setup.qrCode }}
                        />
                        <div className="space-y-2 text-sm">
                            <p className="text-muted-foreground">{t('¿No puedes escanearlo? Escribe esta clave en la app:')}</p>
                            <code className="bg-muted block rounded px-2 py-1 font-mono text-sm break-all select-all">{state.setup.secret}</code>
                        </div>
                    </div>
                    <form onSubmit={confirm} className="flex flex-wrap items-start gap-2">
                        <div className="grid gap-1">
                            <Label htmlFor="two-factor-code" className="sr-only">
                                {t('Código')}
                            </Label>
                            <Input
                                id="two-factor-code"
                                value={confirmForm.data.code}
                                onChange={(e) => confirmForm.setData('code', e.target.value)}
                                inputMode="numeric"
                                maxLength={7}
                                placeholder="123456"
                                autoComplete="one-time-code"
                                className="w-36 text-center font-mono tracking-[0.3em]"
                                autoFocus
                            />
                            <InputError message={confirmForm.errors.code} />
                        </div>
                        <Button type="submit" disabled={confirmForm.processing || confirmForm.data.code.trim() === ''}>
                            {t('Confirmar y activar')}
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.delete(route('two-factor.cancel'), { preserveScroll: true })}>
                            {t('Cancel')}
                        </Button>
                    </form>
                </div>
            ) : (
                <PasswordDialog
                    trigger={<Button>{t('Activar verificación en dos pasos')}</Button>}
                    title={t('Activar verificación en dos pasos')}
                    description={t('Escribe tu contraseña para empezar. Luego escanearás un código QR con tu app de autenticación.')}
                    confirmLabel={t('Continuar')}
                    method="post"
                    url={route('two-factor.enable')}
                />
            )}
        </section>
    );
}

function RecoveryCodes({ codes }: { codes: string[] }) {
    const text = codes.join('\n');
    const download = () => {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([text + '\n'], { type: 'text/plain' }));
        link.download = 'codigos-de-respaldo.txt';
        link.click();
        URL.revokeObjectURL(link.href);
    };

    return (
        <div className="border-warning/40 bg-warning-soft space-y-3 rounded-lg border p-4">
            <p className="text-sm font-medium">{t('Guarda tus códigos de respaldo')}</p>
            <p className="text-muted-foreground text-sm">
                {t('Sirven para entrar si pierdes tu teléfono. Cada código funciona una vez. No se volverán a mostrar.')}
            </p>
            <ul className="grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-sm sm:w-fit">
                {codes.map((code) => (
                    <li key={code}>{code}</li>
                ))}
            </ul>
            <div className="flex gap-2">
                <Button type="button" size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(text)}>
                    <Copy className="size-4" /> {t('Copiar')}
                </Button>
                <Button type="button" size="sm" variant="outline" onClick={download}>
                    <Download className="size-4" /> {t('Descargar')}
                </Button>
            </div>
        </div>
    );
}

interface PasswordDialogProps {
    trigger: ReactElement;
    title: string;
    description: string;
    confirmLabel: string;
    url: string;
    method: 'post' | 'delete';
    destructive?: boolean;
}

/** Asks for the account password before a sensitive change */
function PasswordDialog({ trigger, title, description, confirmLabel, url, method, destructive = false }: PasswordDialogProps) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const [open, setOpen] = useState(false);
    const form = useForm<{ password: string }>({ password: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.submit(method, url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onError: () => passwordInput.current?.focus(),
            onFinish: () => form.reset(),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) {
                    form.clearErrors();
                    form.reset();
                }
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <form className="space-y-6" onSubmit={submit}>
                    <div className="grid gap-2">
                        <Label htmlFor="confirm-password" className="sr-only">
                            {t('Password')}
                        </Label>
                        <Input
                            id="confirm-password"
                            type="password"
                            ref={passwordInput}
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                            placeholder={t('Password')}
                            autoComplete="current-password"
                            autoFocus
                        />
                        <InputError message={form.errors.password} />
                    </div>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                {t('Cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={form.processing || form.data.password === ''}
                        >
                            {confirmLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
