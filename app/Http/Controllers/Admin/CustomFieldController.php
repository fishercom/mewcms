<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\BlockRegistry;
use App\Http\Controllers\Controller;
use App\Models\CmsBlockPattern;
use App\Models\CmsCustomField;
use App\Models\CmsCustomFieldGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomFieldController extends Controller
{
    protected $group_id;

    public function __construct(Request $request)
    {
        $this->group_id = $request->get('group_id');
        if (! $this->group_id) {
            $group = CmsCustomFieldGroup::select()
                ->where('active', true)
                ->orderBy('name', 'desc')
                ->first();
            if ($group) {
                $this->group_id = $group->id;
            }
        }

        Inertia::share('group_id', $this->group_id);
    }

    /**
     * Show the custom fields list.
     */
    public function index(Request $request): Response
    {
        $s = $request->get('s');
        $group_id = $this->group_id;

        $groups = CmsCustomFieldGroup::select()
            ->where('active', true)
            ->orderBy('name', 'desc')
            ->get();

        $items = CmsCustomField::withCount('pages')
            ->where(function ($query) use ($s): void {
                if (! empty($s)) {
                    $query->where('name', 'LIKE', '%'.str_replace(' ', '%', $s).'%');
                }
            })
            ->where('group_id', $group_id)
            ->paginate(15);

        return Inertia::render('admin/custom-fields/index', [
            'items' => $items,
            'groups' => $groups,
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
        $groups = CmsCustomFieldGroup::all();
        $args = [
            'group_id' => $this->group_id,
        ];

        return Inertia::render('admin/custom-fields/create', [
            'item' => $args,
            'groups' => $groups,
            'templates' => CmsCustomField::getAvailableTemplates(),
            'blockTypes' => BlockRegistry::definitions(),
            'blockPatterns' => CmsBlockPattern::forEditor(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'group_id' => 'required|integer|exists:cms_custom_field_groups,id',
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
        $args = [
            'group_id' => $this->group_id,
        ];

        return redirect()->route('custom-fields.index', $args);
    }

    /**
     * Edit a custom field definition.
     */
    public function edit($id, Request $request): Response
    {
        $item = CmsCustomField::find($id);
        $groups = CmsCustomFieldGroup::all();

        return Inertia::render('admin/custom-fields/edit', [
            'item' => $item,
            'groups' => $groups,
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
            'group_id' => 'required|integer|exists:cms_custom_field_groups,id',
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

        $args = [
            'group_id' => $this->group_id,
        ];

        return redirect()->route('custom-fields.index', $args);
    }

    /**
     * Delete a custom field definition.
     */
    public function destroy($id, Request $request): RedirectResponse
    {
        $item = CmsCustomField::findOrFail($id);

        if ($item->pages()->exists()) {
            return back()->withErrors(['error' => __('No se puede eliminar el esquema porque está asignado a uno o más artículos.')]);
        }

        $item->delete();

        return back();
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
