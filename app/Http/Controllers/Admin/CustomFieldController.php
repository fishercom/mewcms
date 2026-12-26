<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\BlockRegistry;
use App\Http\Controllers\Controller;
use App\Models\CmsBlockPattern;
use App\Models\CmsCustomField;
use App\Models\CmsSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomFieldController extends Controller
{
    /**
     * Show the custom fields list.
     */
    public function index(Request $request): Response
    {
        $s = $request->get('s');

        $items = CmsCustomField::withCount('pages')
            ->where(function ($query) use ($s): void {
                if (! empty($s)) {
                    $query->where('name', 'LIKE', '%'.str_replace(' ', '%', $s).'%');
                }
            })
            ->paginate(15);

        return Inertia::render('admin/custom-fields/index', [
            'items' => $items,
            // Shared groups are only worth pointing out when there is more than one site
            'multisite' => CmsSite::count() > 1,
        ]);
    }

    /**
     * Show a custom field definition.
     */
    public function show($id, Request $request): Response
    {
        $item = CmsCustomField::find($id);

        return Inertia::render('admin/custom-fields/view', [
            'item' => $item,
        ]);
    }

    public function create()
    {
        return Inertia::render('admin/custom-fields/create', [
            'item' => [],
            'templates' => CmsCustomField::getAvailableTemplates(),
            'blockTypes' => BlockRegistry::definitions(),
            'blockPatterns' => CmsBlockPattern::forEditor(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'front_view' => 'nullable|string',
            'fields' => 'nullable|array',
            'allowed_blocks' => 'nullable|array',
            'allowed_blocks.*' => 'string|max:60',
            'default_blocks' => 'nullable|array|max:'.BlockRegistry::MAX_BLOCKS,
            'default_blocks.*' => 'array',
            'active' => 'boolean',
        ]);

        $customField = new CmsCustomField($validated);
        $customField->save();

        return redirect()->route('custom-fields.index')->with('success', __('Campo personalizado creado.'));
    }

    /**
     * Edit a custom field definition.
     */
    public function edit($id, Request $request): Response
    {
        $item = CmsCustomField::find($id);

        return Inertia::render('admin/custom-fields/edit', [
            'item' => $item,
            'templates' => CmsCustomField::getAvailableTemplates(),
            'blockTypes' => BlockRegistry::definitions(),
            'blockPatterns' => CmsBlockPattern::forEditor(),
        ]);
    }

    /**
     * Update a custom field definition.
     */
    public function update($id, Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'front_view' => 'nullable|string',
            'fields' => 'nullable|array',
            'allowed_blocks' => 'nullable|array',
            'allowed_blocks.*' => 'string|max:60',
            'default_blocks' => 'nullable|array|max:'.BlockRegistry::MAX_BLOCKS,
            'default_blocks.*' => 'array',
            'active' => 'boolean',
        ]);

        $item = CmsCustomField::findOrFail($id);
        $item->fill($validated);
        $item->save();

        return redirect()->route('custom-fields.index')->with('success', __('Campo personalizado actualizado.'));
    }

    /**
     * Delete a custom field definition.
     */
    public function destroy($id, Request $request): RedirectResponse
    {
        $item = CmsCustomField::findOrFail($id);

        // Pages and posts of every site count: a shared group may be used by another site
        if ($item->isInUse()) {
            return back()->withErrors(['error' => __('No se puede eliminar el esquema porque está asignado a uno o más artículos.')]);
        }

        $item->delete();

        return back()->with('success', __('Campo personalizado eliminado.'));
    }

    public function root()
    {
        $list = CmsCustomField::whereNull('parent_id')->get();

        return response()->json($list);
    }

    public function children(CmsCustomField $custom_field)
    {
        return response()->json($custom_field->children);
    }
}
