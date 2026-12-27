import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { t } from '@/lib/i18n';
import { Role } from '@/types/models/role';

export interface UserForm {
    id?: number;
    username: string;
    email: string;
    password?: string;
    name: string;
    lastname: string;
    role_id: number;
    active: boolean;
    default: boolean;
    [key: string]: string | number | boolean | null | undefined | Record<string, unknown>;
}

interface Props {
    data: UserForm;
    setData: (data: UserForm) => void;
    errors: Record<string, string>;
    processing: boolean;
    roles: Role[];
}

export default function UserFormFields({ data, setData, errors, processing, roles }: Props) {
    return (
        <>
            <div className="grid gap-1.5">
                <Label htmlFor="name">{t('Name')}</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autoFocus
                    tabIndex={1}
                    autoComplete="name"
                    value={data.name}
                    onChange={(e) => setData({ ...data, name: e.target.value })}
                    disabled={processing}
                />
                <InputError message={errors.name} />
            </div>

            <div className="grid gap-1.5">
                <Label htmlFor="lastname">{t('Lastname')}</Label>
                <Input
                    id="lastname"
                    type="text"
                    tabIndex={2}
                    autoComplete="lastname"
                    value={data.lastname}
                    onChange={(e) => setData({ ...data, lastname: e.target.value })}
                    disabled={processing}
                />
                <InputError message={errors.lastname} />
            </div>

            <div className="grid gap-1.5">
                <Label htmlFor="username">{t('Username')}</Label>
                <Input
                    id="username"
                    type="text"
                    tabIndex={3}
                    autoComplete="username"
                    value={data.username}
                    onChange={(e) => setData({ ...data, username: e.target.value })}
                    disabled={processing}
                />
                <InputError message={errors.username} />
            </div>

            <div className="grid gap-1.5">
                <Label htmlFor="email">{t('Email')}</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    tabIndex={4}
                    autoComplete="email"
                    value={data.email}
                    onChange={(e) => setData({ ...data, email: e.target.value })}
                    disabled={processing}
                />
                <InputError message={errors.email} />
            </div>

            <div className="grid gap-1.5">
                <Label htmlFor="password">{t('Password')}</Label>
                <Input
                    id="password"
                    type="password"
                    tabIndex={5}
                    autoComplete="new-password"
                    value={data.password}
                    onChange={(e) => setData({ ...data, password: e.target.value })}
                    disabled={processing}
                />
                <InputError message={errors.password} />
            </div>

            <div className="grid gap-1.5">
                <Label htmlFor="role_id">{t('Role')}</Label>
                <Select
                    value={data.role_id.toString()}
                    onValueChange={(value) => setData({ ...data, role_id: Number(value) })}
                    disabled={processing}
                >
                    <SelectTrigger>
                        <SelectValue placeholder={t('Select a role')} />
                    </SelectTrigger>
                    <SelectContent>
                        {roles.map((role) => (
                            <SelectItem key={role.id} value={role.id.toString()}>
                                {role.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={errors.role_id} />
            </div>

            <div className="flex items-center space-x-3">
                <Checkbox
                    id="active"
                    name="active"
                    checked={Boolean(data.active)}
                    onClick={() => setData({ ...data, active: !data.active })}
                    tabIndex={7}
                />
                <Label htmlFor="active">{t('Active')}</Label>
            </div>

            <div className="flex items-center space-x-3">
                <Checkbox
                    id="default"
                    name="default"
                    checked={Boolean(data.default)}
                    onClick={() => setData({ ...data, default: !data.default })}
                    tabIndex={8}
                />
                <Label htmlFor="default">{t('Default')}</Label>
            </div>
        </>
    );
}
