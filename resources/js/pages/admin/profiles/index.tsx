import { Badge } from '@/components/ui/badge';
import { useEffect, useState } from 'react';

import { deleteProfile, getProfiles } from '@/services/profiles';
import { router, usePage } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { PaginationNav } from '@/components/ui/pagination-nav';
import ModuleLayout from '@/layouts/module/layout';
import { t } from '@/lib/i18n';
import { Pagination, Profile } from '@/types';
import { Input } from '@headlessui/react';
import { format } from 'date-fns';
import { Check, Edit, Plus, Search, Trash2 } from 'lucide-react';

export default function Index() {
    const { items } = usePage<{ items: Pagination<Profile> }>().props;
    const [query, setQuery] = useState({ s: '' });

    useEffect(() => {
        if (query.s) {
            getProfiles(query);
        }
    }, [query]);

    const handleSearch = (e: React.ChangeEvent<HTMLInputElement>) => {
        const { value } = e.target;
        setQuery({ s: value });
    };

    const deleteProfileHandler = (id: number) => {
        deleteProfile(id);
    };

    return (
        <ModuleLayout>
            <div className="relative">
                <div className="flex flex-col items-center justify-between space-y-3 pb-4 md:flex-row md:space-y-0 md:space-x-4">
                    <div className="w-full md:w-3/4">
                        <form className="flex items-center">
                            <label htmlFor="simple-search" className="sr-only">
                                {t('Search')}
                            </label>
                            <div className="relative w-full">
                                <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2">
                                    <Search />
                                </div>
                                <Input
                                    type="text"
                                    autoFocus
                                    value={query.s ?? ''}
                                    onChange={handleSearch}
                                    className="border-border-strong block w-full rounded-md border p-2 pl-10 text-sm"
                                    placeholder={t('Buscar')}
                                />
                            </div>
                        </form>
                    </div>
                    <div className="flex w-full justify-end md:w-auto">
                        <Button
                            onClick={() => router.visit('/admin/profiles/create')}
                            className="bg-primary text-primary-foreground hover:bg-primary/90 flex items-center gap-1.5"
                        >
                            <Plus className="h-4 w-4" />
                            <span>{t('Agregar Perfil')}</span>
                        </Button>
                    </div>
                </div>
                <div className="overflow-x-auto">
                    <table className="text-muted-foreground w-full text-left text-sm">
                        <thead className="bg-table-header text-muted-foreground text-xs uppercase">
                            <tr>
                                <th scope="col" className="rounded-l-md px-4 py-3">
                                    {t('Name')}
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    {t('Active')}
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    {t('Acceso')}
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    {t('Created Date')}
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    {t('Updated Date')}
                                </th>
                                <th scope="col" className="rounded-r-md px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.data.map((item: Profile) => {
                                return (
                                    <tr key={item.id} className="border-b">
                                        <th scope="row" className="text-foreground px-4 py-3 font-medium whitespace-nowrap">
                                            {item.name}
                                        </th>
                                        <td className="px-4 py-3">{item.active ? <Check /> : <></>}</td>
                                        <td className="px-4 py-3">
                                            {item.sa ? (
                                                <Badge>{t('Superadministrador')}</Badge>
                                            ) : item.all_sites === false ? (
                                                <Badge variant="outline">
                                                    {item.sites_count === 1 ? t('1 sitio') : t(':count sitios', { count: item.sites_count ?? 0 })}
                                                </Badge>
                                            ) : (
                                                <Badge variant="secondary">{t('Todos los sitios')}</Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">{format(item.created_at, 'dd/MM/yyyy HH:mm')}</td>
                                        <td className="px-4 py-3">{format(item.updated_at, 'dd/MM/yyyy HH:mm')}</td>
                                        <td className="flex items-center justify-end gap-2 px-4 py-3">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="flex h-8 items-center gap-1 px-2.5"
                                                onClick={() => router.visit(route('profiles.edit', item.id))}
                                            >
                                                <Edit className="h-3.5 w-3.5" />
                                                <span>{t('Editar')}</span>
                                            </Button>

                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive hover:bg-destructive/10 hover:text-destructive flex h-8 items-center gap-1 px-2.5"
                                                onClick={() => deleteProfileHandler(item.id)}
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                                <span>{t('Eliminar')}</span>
                                            </Button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                {items.links && <PaginationNav data={items} />}
            </div>
        </ModuleLayout>
    );
}
