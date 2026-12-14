<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CmsForm;
use App\Models\CmsFormField;
use App\Support\Sites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FormController extends Controller
{
    public function index(Request $request): Response
    {
        $s = $request->get('s');

        $items = CmsForm::withCount('fields')
            ->where(function ($query) use ($s): void {
                if (! empty($s)) {
                    $query->where('name', 'LIKE', '%'.str_replace(' ', '%', $s).'%')
                        ->orWhere('alias', 'LIKE', '%'.str_replace(' ', '%', $s).'%');
                }
            })
            ->paginate(15);

        return Inertia::render('admin/forms/index', [
            'items' => $items,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/forms/create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'alias' => ['required', 'string', 'max:255', Sites::unique('cms_forms', 'alias')],
            'info' => 'nullable|string',
            'recipients' => ['nullable', 'string', 'max:1024', $this->emailList()],
            'color' => 'nullable|string|max:7',
            'active' => 'boolean',
            'fields' => 'nullable|array',
            'fields.*.name' => 'required|string|max:255',
            'fields.*.alias' => 'required|string|max:255',
            'fields.*.type' => 'required|string|max:15',
            'fields.*.options' => 'nullable',
            'fields.*.active' => 'boolean',
            ...$this->optionSettingsRules(),
        ]);

        $form = CmsForm::create([
            'name' => $data['name'],
            'alias' => $data['alias'],
            'info' => $data['info'] ?? null,
            'recipients' => implode(', ', CmsFormField::parseEmails($data['recipients'] ?? null)) ?: null,
            'color' => $data['color'] ?? null,
            'active' => $data['active'] ?? true,
        ]);

        if (! empty($data['fields'])) {
            foreach ($data['fields'] as $fieldData) {
                $form->fields()->create($this->fieldData($fieldData));
            }
        }

        return redirect()->route('forms.index')->with('success', __('Formulario creado con éxito.'));
    }

    public function edit(int $id): Response
    {
        $item = CmsForm::with('fields')->findOrFail($id);
        $item->makeVisible('recipients');
        $item->fields->each->makeVisible('option_settings');

        return Inertia::render('admin/forms/edit', [
            'item' => $item,
        ]);
    }

    public function update(int $id, Request $request): RedirectResponse
    {
        $form = CmsForm::findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'alias' => ['required', 'string', 'max:255', Sites::unique('cms_forms', 'alias', $id)],
            'info' => 'nullable|string',
            'recipients' => ['nullable', 'string', 'max:1024', $this->emailList()],
            'color' => 'nullable|string|max:7',
            'active' => 'boolean',
            'fields' => 'nullable|array',
            'fields.*.id' => 'nullable|integer',
            'fields.*.name' => 'required|string|max:255',
            'fields.*.alias' => 'required|string|max:255',
            'fields.*.type' => 'required|string|max:15',
            'fields.*.options' => 'nullable',
            'fields.*.active' => 'boolean',
            ...$this->optionSettingsRules(),
        ]);

        $form->update([
            'name' => $data['name'],
            'alias' => $data['alias'],
            'info' => $data['info'] ?? null,
            'recipients' => implode(', ', CmsFormField::parseEmails($data['recipients'] ?? null)) ?: null,
            'color' => $data['color'] ?? null,
            'active' => $data['active'] ?? true,
        ]);

        // Sync fields
        $keepIds = [];
        if (! empty($data['fields'])) {
            foreach ($data['fields'] as $fieldData) {
                $fieldData = $this->fieldData($fieldData);
                if (! empty($fieldData['id'])) {
                    $field = CmsFormField::findOrFail($fieldData['id']);
                    $field->update($fieldData);
                    $keepIds[] = $field->id;
                } else {
                    $field = $form->fields()->create($fieldData);
                    $keepIds[] = $field->id;
                }
            }
        }

        // Delete removed fields
        $form->fields()->whereNotIn('id', $keepIds)->delete();

        return redirect()->route('forms.index')->with('success', __('Formulario actualizado.'));
    }

    public function destroy(int $id): RedirectResponse
    {
        $form = CmsForm::findOrFail($id);
        $form->delete();

        return redirect()->route('forms.index')->with('success', __('Formulario eliminado.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function optionSettingsRules(): array
    {
        return [
            'fields.*.option_settings' => 'nullable|array',
            'fields.*.option_settings.*' => 'nullable|array',
            'fields.*.option_settings.*.image' => 'nullable|string|max:2048',
            'fields.*.option_settings.*.recipients' => ['nullable', 'string', 'max:1024', $this->emailList()],
        ];
    }

    /** A list of emails separated by commas, semicolons, spaces or new lines */
    private function emailList(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            foreach (CmsFormField::parseEmails((string) $value) as $email) {
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $fail(__('":email" no es un correo válido.', ['email' => $email]));

                    return;
                }
            }
        };
    }

    /**
     * A field as it is saved: the option settings only on choice fields, in step with the options.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function fieldData(array $field): array
    {
        $options = is_array($field['options'] ?? null) ? $field['options'] : null;
        $field['option_settings'] = in_array($field['type'] ?? '', ['select', 'radio', 'checkbox'], true)
            ? CmsFormField::normalizeOptionSettings($options, $field['option_settings'] ?? null)
            : null;

        return $field;
    }
}
