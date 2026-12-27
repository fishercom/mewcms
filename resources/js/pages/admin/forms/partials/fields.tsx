import QuickMediaDrawer from '@/components/quick-media-drawer';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { CmsForm, CmsFormField, CmsFormOptionSetting } from '@/types/models/cms-form';
import { CircleDot, Image as ImageIcon, ImageOff, List, Plus, Settings, Trash2, X } from 'lucide-react';
import { useState } from 'react';

const OPTION_INPUT =
    'border-border bg-card text-foreground focus:ring-primary/40 min-w-0 rounded-lg border px-2.5 py-1.5 text-xs focus:ring-1 focus:outline-none dark:bg-transparent';

interface Props {
    data: Partial<CmsForm> & { fields: CmsFormField[] };
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    setData: (data: any) => void;
    errors: Record<string, string>;
}

export default function FormFields({ data, setData, errors }: Props) {
    const handleAddField = () => {
        const nextFields: CmsFormField[] = [
            ...data.fields,
            {
                name: '',
                alias: '',
                type: 'text',
                options: null,
                active: true,
            },
        ];
        setData({ ...data, fields: nextFields });
    };

    const handleRemoveField = (index: number) => {
        const nextFields = data.fields.filter((_, idx) => idx !== index);
        setData({ ...data, fields: nextFields });
    };

    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const handleFieldChange = (index: number, key: keyof CmsFormField, value: any) => {
        const nextFields = data.fields.map((field, idx) => {
            if (idx === index) {
                const updated = { ...field, [key]: value };
                // Auto slugify alias from name if alias is empty/same
                if (key === 'name' && (!field.alias || field.alias === field.name.toLowerCase().replace(/[^a-z0-9]/g, '_'))) {
                    updated.alias = value.toLowerCase().replace(/[^a-z0-9]/g, '_');
                }
                return updated;
            }
            return field;
        });
        setData({ ...data, fields: nextFields });
    };

    // The options and their settings go together, position by position
    const updateOptions = (index: number, change: (options: string[], settings: (CmsFormOptionSetting | null)[]) => void) => {
        const field = data.fields[index];
        const options = [...(field.options ?? [])];
        const settings = options.map((_, oIdx) => field.option_settings?.[oIdx] ?? null);
        change(options, settings);
        const nextFields = data.fields.map((f, idx) => (idx === index ? { ...f, options, option_settings: settings } : f));
        setData({ ...data, fields: nextFields });
    };

    const handleAddOption = (index: number) =>
        updateOptions(index, (options, settings) => {
            options.push('');
            settings.push(null);
        });

    const handleRemoveOption = (index: number, oIdx: number) =>
        updateOptions(index, (options, settings) => {
            options.splice(oIdx, 1);
            settings.splice(oIdx, 1);
        });

    const handleOptionChange = (index: number, oIdx: number, value: string) =>
        updateOptions(index, (options) => {
            options[oIdx] = value;
        });

    const handleOptionSetting = (index: number, oIdx: number, key: keyof CmsFormOptionSetting, value: string | null) =>
        updateOptions(index, (_, settings) => {
            settings[oIdx] = { ...(settings[oIdx] ?? {}), [key]: value };
        });

    const [picking, setPicking] = useState<{ field: number; option: number } | null>(null);

    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const handleFormChange = (key: keyof CmsForm, value: any) => {
        const updated = { ...data, [key]: value };
        if (key === 'name' && (!data.alias || data.alias === data.name?.toLowerCase().replace(/[^a-z0-9]/g, '_'))) {
            updated.alias = value.toLowerCase().replace(/[^a-z0-9]/g, '_');
        }
        setData(updated);
    };

    return (
        <>
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {/* Left Column: Form Settings */}
                <div className="space-y-4 lg:col-span-4">
                    <div className="border-border bg-card space-y-4 rounded-xl border p-5 shadow-xs">
                        <h3 className="border-border text-foreground flex items-center gap-1.5 border-b pb-3 text-sm font-bold">
                            <Settings className="text-primary h-4 w-4" />
                            <span>{t('Ajustes del Formulario')}</span>
                        </h3>

                        <div className="space-y-1">
                            <label className="text-muted-foreground text-xs font-semibold">{t('Nombre')}</label>
                            <input
                                type="text"
                                required
                                value={data.name || ''}
                                onChange={(e) => handleFormChange('name', e.target.value)}
                                className="border-border text-foreground focus-visible:ring-destructive/40 w-full rounded-lg border bg-transparent px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none"
                                placeholder={t('Ej. Formulario de Contacto')}
                            />
                            {errors.name && <p className="text-destructive text-xs">{errors.name}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-muted-foreground text-xs font-semibold">{t('Alias (Clave única)')}</label>
                            <input
                                type="text"
                                required
                                value={data.alias || ''}
                                onChange={(e) => handleFormChange('alias', e.target.value)}
                                className="border-border text-foreground focus-visible:ring-destructive/40 w-full rounded-lg border bg-transparent px-3 py-2 font-mono text-sm focus-visible:ring-2 focus-visible:outline-none"
                                placeholder={t('Ej. contacto_general')}
                            />
                            {errors.alias && <p className="text-destructive text-xs">{errors.alias}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-muted-foreground text-xs font-semibold">{t('Información / Descripción')}</label>
                            <textarea
                                value={data.info || ''}
                                onChange={(e) => handleFormChange('info', e.target.value)}
                                rows={3}
                                className="border-border text-foreground focus-visible:ring-destructive/40 w-full rounded-lg border bg-transparent px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none"
                                placeholder={t('Info de ayuda o descripción del propósito del formulario')}
                            />
                            {errors.info && <p className="text-destructive text-xs">{errors.info}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-muted-foreground text-xs font-semibold">{t('Correos destinatarios')}</label>
                            <textarea
                                value={data.recipients || ''}
                                onChange={(e) => handleFormChange('recipients', e.target.value)}
                                rows={2}
                                className="border-border text-foreground focus-visible:ring-destructive/40 w-full rounded-lg border bg-transparent px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none"
                                placeholder={t('correo@ejemplo.com, otro@ejemplo.com')}
                            />
                            {errors.recipients && <p className="text-destructive text-xs">{errors.recipients}</p>}
                        </div>

                        <div className="flex items-center gap-3 pt-2">
                            <input
                                type="checkbox"
                                id="form_active"
                                checked={data.active ?? true}
                                onChange={(e) => handleFormChange('active', e.target.checked)}
                                className="border-border text-primary focus:ring-primary/40 h-4 w-4 rounded-sm bg-transparent focus:ring-2"
                            />
                            <label htmlFor="form_active" className="text-muted-foreground cursor-pointer text-xs font-semibold">
                                {t('Formulario Activo')}
                            </label>
                        </div>
                    </div>
                </div>

                {/* Right Column: Dynamic Form Fields Schema Builder */}
                <div className="space-y-4 lg:col-span-8">
                    <div className="border-border bg-card space-y-4 rounded-xl border p-5 shadow-xs">
                        <div className="border-border flex items-center justify-between border-b pb-3">
                            <h3 className="text-foreground flex items-center gap-1.5 text-sm font-bold">
                                <List className="text-primary h-4 w-4" />
                                <span>{t('Campos del Formulario')}</span>
                            </h3>
                            <Button
                                type="button"
                                onClick={handleAddField}
                                variant="outline"
                                size="sm"
                                className="flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                <span>{t('Añadir Campo')}</span>
                            </Button>
                        </div>

                        {data.fields.length > 0 ? (
                            <div className="max-h-[500px] space-y-4 overflow-y-auto pr-1">
                                {data.fields.map((field, idx) => (
                                    <div key={idx} className="border-border bg-muted/50 relative space-y-3 rounded-xl border p-4">
                                        <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                            <div className="space-y-1">
                                                <label className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">
                                                    {t('Etiqueta')}
                                                </label>
                                                <input
                                                    type="text"
                                                    required
                                                    value={field.name}
                                                    onChange={(e) => handleFieldChange(idx, 'name', e.target.value)}
                                                    className="border-border bg-card text-foreground focus:ring-primary/40 w-full rounded-lg border px-2.5 py-1.5 text-xs focus:ring-1 focus:outline-none dark:bg-transparent"
                                                    placeholder={t('Ej. Correo Electrónico')}
                                                />
                                            </div>

                                            <div className="space-y-1">
                                                <label className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">
                                                    {t('Clave')}
                                                </label>
                                                <input
                                                    type="text"
                                                    required
                                                    value={field.alias}
                                                    onChange={(e) => handleFieldChange(idx, 'alias', e.target.value)}
                                                    className="border-border bg-card text-foreground focus:ring-primary/40 w-full rounded-lg border px-2.5 py-1.5 font-mono text-xs focus:ring-1 focus:outline-none dark:bg-transparent"
                                                    placeholder={t('Ej. email')}
                                                />
                                            </div>

                                            <div className="space-y-1">
                                                <label className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">
                                                    {t('Tipo de Entrada')}
                                                </label>
                                                <select
                                                    value={field.type}
                                                    onChange={(e) => handleFieldChange(idx, 'type', e.target.value as CmsFormField['type'])}
                                                    className="border-border bg-card text-foreground focus:ring-primary/40 h-[38px] w-full rounded-md border px-2 text-sm focus:ring-1 focus:outline-none dark:bg-transparent"
                                                >
                                                    <option value="text">{t('Texto simple')}</option>
                                                    <option value="email">{t('Email')}</option>
                                                    <option value="tel">{t('Teléfono')}</option>
                                                    <option value="textarea">{t('Área de Texto (Textarea)')}</option>
                                                    <option value="select">{t('Selector (Dropdown)')}</option>
                                                    <option value="checkbox">{t('Opción Múltiple (Checkboxes)')}</option>
                                                    <option value="radio">{t('Opción Única (Radio Buttons)')}</option>
                                                </select>
                                            </div>
                                        </div>

                                        {/* The options of select/checkbox/radio: each with an optional image and recipients */}
                                        {['select', 'checkbox', 'radio'].includes(field.type) && (
                                            <div className="space-y-2">
                                                <label className="text-muted-foreground flex items-center gap-1 text-xs font-semibold tracking-wider uppercase">
                                                    <CircleDot className="text-primary h-3 w-3" />
                                                    <span>{t('Opciones')}</span>
                                                </label>
                                                {(field.options ?? []).map((option, oIdx) => {
                                                    const settings = field.option_settings?.[oIdx] ?? null;
                                                    return (
                                                        <div key={oIdx} className="flex items-center gap-2">
                                                            <button
                                                                type="button"
                                                                onClick={() => setPicking({ field: idx, option: oIdx })}
                                                                className="border-border bg-card hover:border-primary/50 flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-md border"
                                                                title={t('Imagen de la opción')}
                                                            >
                                                                {settings?.image ? (
                                                                    <img src={settings.image} alt="" className="h-full w-full object-contain p-0.5" />
                                                                ) : (
                                                                    <ImageIcon className="text-muted-foreground h-3.5 w-3.5" />
                                                                )}
                                                            </button>
                                                            <input
                                                                type="text"
                                                                required
                                                                value={option}
                                                                onChange={(e) => handleOptionChange(idx, oIdx, e.target.value)}
                                                                className={cn(OPTION_INPUT, 'w-2/5')}
                                                                placeholder={t('Opción')}
                                                            />
                                                            <input
                                                                type="text"
                                                                value={settings?.recipients ?? ''}
                                                                onChange={(e) => handleOptionSetting(idx, oIdx, 'recipients', e.target.value)}
                                                                className={cn(OPTION_INPUT, 'flex-1')}
                                                                placeholder={t('Correos destinatarios (opcional)')}
                                                            />
                                                            {settings?.image && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleOptionSetting(idx, oIdx, 'image', null)}
                                                                    className="text-muted-foreground hover:text-foreground"
                                                                    title={t('Quitar imagen')}
                                                                >
                                                                    <ImageOff className="h-3.5 w-3.5" />
                                                                </button>
                                                            )}
                                                            <button
                                                                type="button"
                                                                onClick={() => handleRemoveOption(idx, oIdx)}
                                                                className="text-muted-foreground hover:text-destructive"
                                                                title={t('Eliminar opción')}
                                                            >
                                                                <X className="h-3.5 w-3.5" />
                                                            </button>
                                                        </div>
                                                    );
                                                })}
                                                {errors[`fields.${idx}.option_settings`] && (
                                                    <p className="text-destructive text-xs">{errors[`fields.${idx}.option_settings`]}</p>
                                                )}
                                                {Object.entries(errors)
                                                    .filter(([key]) => key.startsWith(`fields.${idx}.option_settings.`))
                                                    .map(([key, message]) => (
                                                        <p key={key} className="text-destructive text-xs">
                                                            {message}
                                                        </p>
                                                    ))}
                                                <button
                                                    type="button"
                                                    onClick={() => handleAddOption(idx)}
                                                    className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline"
                                                >
                                                    <Plus className="h-3.5 w-3.5" />
                                                    <span>{t('Añadir opción')}</span>
                                                </button>
                                            </div>
                                        )}

                                        <div className="text-muted-foreground flex items-center justify-between pt-1 text-xs">
                                            <div className="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    id={`field_active_${idx}`}
                                                    checked={field.active}
                                                    onChange={(e) => handleFieldChange(idx, 'active', e.target.checked)}
                                                    className="border-border text-primary h-3.5 w-3.5 rounded-sm bg-transparent"
                                                />
                                                <label htmlFor={`field_active_${idx}`} className="cursor-pointer font-medium">
                                                    {t('Campo Activo')}
                                                </label>
                                            </div>

                                            <button
                                                type="button"
                                                onClick={() => handleRemoveField(idx)}
                                                className="text-destructive hover:text-destructive inline-flex items-center gap-1 transition-colors"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                                <span>{t('Eliminar Campo')}</span>
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="border-border text-muted-foreground rounded-xl border border-dashed py-12 text-center">
                                <List className="text-muted-foreground/70 mx-auto mb-2 h-8 w-8" />
                                <p className="text-xs">{t('No hay campos añadidos a este formulario. Haz clic en "Añadir Campo" para empezar.')}</p>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            <QuickMediaDrawer
                isOpen={picking !== null}
                onClose={() => setPicking(null)}
                onSelect={(url) => {
                    if (picking) {
                        handleOptionSetting(picking.field, picking.option, 'image', url);
                    }
                    setPicking(null);
                }}
            />
        </>
    );
}
