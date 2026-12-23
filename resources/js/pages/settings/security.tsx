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
import { Head, useForm } from '@inertiajs/react';
import { format, formatDistanceToNow } from 'date-fns';
import { enUS, es } from 'date-fns/locale';
import { CheckCircle2, Monitor, Smartphone, XCircle } from 'lucide-react';
import { FormEventHandler, useRef, useState } from 'react';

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
    ip_address: string | null;
    device: string;
    created_at: string | null;
}

interface Props {
    sessions: SessionItem[];
    sessionsListable: boolean;
    logins: LoginItem[];
}

const breadcrumbs: BreadcrumbItem[] = generateBreadcrumb(t('Seguridad'), '', route('security.edit'));

const dateLocale = () => (getLocale() === 'en' ? enUS : es);
const ago = (iso: string) => formatDistanceToNow(new Date(iso), { addSuffix: true, locale: dateLocale() });
const when = (iso: string) => format(new Date(iso), getLocale() === 'en' ? 'MMM d, yyyy HH:mm' : 'd MMM yyyy, HH:mm', { locale: dateLocale() });

export default function Security({ sessions, sessionsListable, logins }: Props) {
    const others = sessions.filter((session) => !session.current).length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Seguridad')} />

            <SettingsLayout>
                <div className="space-y-10">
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
                                {t(
                                    'La lista de sesiones solo está disponible cuando las sesiones se guardan en la base de datos. Igual puedes cerrar las demás sesiones.',
                                )}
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
                                                {login.successful ? t('Inicio de sesión correcto') : t('Contraseña incorrecta')}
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
    const passwordInput = useRef<HTMLInputElement>(null);
    const [open, setOpen] = useState(false);
    const { data, setData, delete: destroy, processing, reset, errors, clearErrors } = useForm<{ password: string }>({ password: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        destroy(route('security.sessions.destroy'), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onError: () => passwordInput.current?.focus(),
            onFinish: () => reset(),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) {
                    clearErrors();
                    reset();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" disabled={disabled}>
                    {t('Cerrar las demás sesiones')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Cerrar las demás sesiones')}</DialogTitle>
                <DialogDescription>
                    {t(
                        'Se cerrará tu sesión en todos los demás navegadores y dispositivos. Esta sesión sigue abierta. Escribe tu contraseña para confirmar.',
                    )}
                </DialogDescription>
                <form className="space-y-6" onSubmit={submit}>
                    <div className="grid gap-2">
                        <Label htmlFor="sessions-password" className="sr-only">
                            {t('Password')}
                        </Label>
                        <Input
                            id="sessions-password"
                            type="password"
                            ref={passwordInput}
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder={t('Password')}
                            autoComplete="current-password"
                            autoFocus
                        />
                        <InputError message={errors.password} />
                    </div>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                {t('Cancel')}
                            </Button>
                        </DialogClose>
                        <Button type="submit" disabled={processing || data.password === ''}>
                            {t('Cerrar las demás sesiones')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
