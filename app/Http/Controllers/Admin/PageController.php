<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\BlockRegistry;
use App\Http\Controllers\Admin\Concerns\BulkContentActions;
use App\Http\Controllers\Admin\Concerns\ContentLanguage;
use App\Http\Controllers\Admin\Concerns\TranslatesContent;
use App\Http\Controllers\Controller;
use App\Models\AdmAction;
use App\Models\CmsBlockPattern;
use App\Models\CmsCustomField;
use App\Models\CmsPage;
use App\Models\CmsTag;
use App\Support\ContentVersions;
use App\Support\FrontCache;
use App\Support\ListingPages;
use App\Support\Locales;
use App\Support\PageMenus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    use BulkContentActions;
    use ContentLanguage;
    use TranslatesContent;

    /** Form fields saved through relations, not as page columns. */
    protected const RELATION_FIELDS = ['tag_ids', 'menu_ids', 'menus_managed'];

    protected $parent_id;

    public function __construct(Request $request)
    {
        $this->parent_id = $request->get('parent_id');

        Inertia::share('lang_id', fn (): ?int => $this->langId());
        Inertia::share('parent_id', $this->parent_id);
    }

    /**
     * Show the user's profile settings page.
     */
    public function index(Request $request): Response
    {
        $s = $request->get('s');
        $trash = $request->boolean('trash');

        $query = ($trash ? CmsPage::onlyTrashed() : CmsPage::query())
            ->with(['schema', 'parent' => fn ($query) => $query->withTrashed()])
            ->tap(fn ($query) => $this->inContentLanguage($query));

        if (! empty($s)) {
            $query->where('title', 'LIKE', '%'.str_replace(' ', '%', $s).'%');
        }

        $allPages = $trash ? $query->latest('deleted_at')->get() : $query->orderBy('position')->get();

        // The trash is a flat list: parents may not be in it
        if (empty($s) && ! $trash) {
            $sortedPages = [];
            $this->buildTree($allPages, null, $sortedPages);
            $items = collect($sortedPages);
        } else {
            $items = $allPages;
        }

        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 15;
        $currentItems = $items->slice(($currentPage - 1) * $perPage, $perPage)->values();
        $paginated = new LengthAwarePaginator(
            $currentItems,
            $items->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return Inertia::render('admin/pages/index', [
            'items' => $items->values(),
            'paging' => $paginated,
            'filters' => $request->only(['s', 'status', 'schema_id', 'trash']),
            'trashCount' => $this->inContentLanguage(CmsPage::onlyTrashed())->count(),
        ]);
    }

    public function create(Request $request)
    {
        $options = $this->templateOptions();

        // New pages start with the standard page template
        $schemaId = $request->get('schema_id') ?? $options['templates']->firstWhere('value', 'front/templates/page')['schema_ids'][0] ?? null;
        $schema = $schemaId ? CmsCustomField::find($schemaId) : null;

        $args = [
            'id' => null,
            'lang_id' => $this->langId(),
            'parent_id' => null,
            'schema_id' => $schemaId,
            'title' => '',
            'content' => '',
            'blocks' => [],
            'excerpt' => '',
            'featured_image' => '',
            'status' => 'published',
            'published_at' => null,
            'metadata' => new \stdClass,
            'slug' => '',
            'active' => true,
        ];

        $parents = $this->inContentLanguage(CmsPage::query())
            ->where('active', 1)
            ->get()
            ->filter(fn ($page): bool => ! $page->schema?->isUnique())
            ->values();

        return Inertia::render('admin/pages/create', [
            'blockTypes' => BlockRegistry::definitions(),
            'blockPatterns' => CmsBlockPattern::forEditor(),
            'item' => $args,
            'schema' => $schema,
            ...$options,
            'parents' => $parents,
            'tags' => CmsTag::options(),
            'menus' => PageMenus::options(),
        ]);
    }

    public function store(Request $request)
    {
        // A new page takes the language of the site it is created in
        $data = ['lang_id' => $this->langId()] + $this->validatedData($request);

        $schemaId = $request->input('schema_id');
        $schema = $schemaId ? CmsCustomField::find($schemaId) : null;
        $parentId = $request->input('parent_id');

        if ($schema && $schema->isUnique()) {
            if ($this->inContentLanguage(CmsPage::where('schema_id', $schema->id))->exists()) {
                return back()->withErrors(['schema_id' => __('Esta plantilla es única y ya está asignada a otra página.')]);
            }
            if ($parentId !== null) {
                return back()->withErrors(['parent_id' => __('Una plantilla única no puede tener una página superior.')]);
            }
        }

        if ($parentId !== null) {
            $parent = CmsPage::find($parentId);
            if ($parent && $parent->schema && $parent->schema->isUnique()) {
                return back()->withErrors(['parent_id' => __('No se pueden crear subpáginas bajo una plantilla única.')]);
            }
        }

        $page = new CmsPage(Arr::except($data, self::RELATION_FIELDS));
        $page->save();

        $page->tags()->sync($data['tag_ids'] ?? []);
        $this->syncMenus($request, $page, $data);

        // Tag counts change with the pivot sync, which fires no model events
        FrontCache::flush();

        $page->recordSave($request->user()?->id);

        if ($request->boolean('stay')) {
            return redirect()->route('pages.edit', $page->id)->with('success', __('Página creada.'));
        }

        $args = [
            'lang_id' => $this->langId(),
            'parent_id' => null,
        ];

        return redirect()->route('pages.index', $args)->with('success', __('Página creada.'));
    }

    /**
     * Show the user's profile settings page.
     */
    public function edit($id, Request $request): Response
    {
        $item = CmsPage::with(['schema', 'tags'])->findOrFail($id);
        $descendantIds = $item->getAllDescendantIds();

        // The editor works in the page's language: its parent options and lists are that language's
        $this->editIn($request, $item->lang_id);

        $parents = $this->inContentLanguage(CmsPage::query())
            ->where('id', '!=', $id)
            ->where('active', 1)
            ->get()
            ->filter(function ($page) use ($descendantIds): bool {
                if (in_array($page->id, $descendantIds)) {
                    return false;
                }

                return ! $page->schema?->isUnique();
            })
            ->values();

        return Inertia::render('admin/pages/edit', [
            'blockTypes' => BlockRegistry::definitions(),
            'blockPatterns' => CmsBlockPattern::forEditor(),
            'item' => $item,
            'schema' => $item?->schema,
            ...$this->templateOptions($item),
            'parents' => $parents,
            'tags' => CmsTag::options(),
            'menus' => PageMenus::options(),
            'menuIds' => PageMenus::membership($item),
            'autosave' => $item->pendingAutosave($request->user()->id),
            'translations' => $this->translationOptions($item),
            // Only when other pages list the same entries: which one is the main listing
            'listingChoices' => ListingPages::choicesFor($item),
        ]);
    }

    /**
     * Make this page the main listing of a kind of entry it lists (when several pages do).
     */
    public function listing(Request $request, int $page): RedirectResponse
    {
        abort_unless($request->user()?->hasAdminPermission('pages', AdmAction::MANAGE), 403);
        $item = CmsPage::findOrFail($page);
        $type = (string) $request->validate(['type' => 'required|string|max:100'])['type'];
        abort_unless(array_key_exists($type, ListingPages::listedBy($item)), 422);

        ListingPages::choose($type, $item->id);

        return back()->with('success', __('Página principal del listado guardada.'));
    }

    /**
     * Start the page's version in another language of the site: a draft copy with the
     * same content, below the version of its parent page in that language. Opens the
     * version instead when there is one already.
     */
    public function translate($id, int $lang, Request $request): RedirectResponse
    {
        $item = CmsPage::findOrFail($id);
        $target = $this->targetLanguage($lang);

        $version = $item->translationIn($target->id);
        if (! $version) {
            $version = ContentVersions::create($item, $target, $request->user()?->id);
            FrontCache::flush();
        }

        Locales::choose($request, $target->id);

        return redirect()->route('pages.edit', $version->id)
            ->with('success', __('Versión en :lang lista para traducir.', ['lang' => $target->name]));
    }

    /**
     * Update a page.
     */
    public function update($id, Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);

        $schemaId = $request->input('schema_id');
        $schema = $schemaId ? CmsCustomField::find($schemaId) : null;
        $parentId = $request->input('parent_id');
        $item = CmsPage::findOrFail($id);

        if ($schema && $schema->isUnique()) {
            if (Locales::scope(CmsPage::where('schema_id', $schema->id)->where('id', '!=', $id), Locales::forContent($item->lang_id)?->id)->exists()) {
                return back()->withErrors(['schema_id' => __('Esta plantilla es única y ya está asignada a otra página.')]);
            }
            if ($parentId !== null) {
                return back()->withErrors(['parent_id' => __('Una plantilla única no puede tener una página superior.')]);
            }
        }

        if ($parentId !== null) {
            $parent = CmsPage::find($parentId);
            if ($parent && $parent->schema && $parent->schema->isUnique()) {
                return back()->withErrors(['parent_id' => __('No se pueden crear subpáginas bajo una plantilla única.')]);
            }
            if ($parentId == $id) {
                return back()->withErrors(['parent_id' => __('Una página no puede ser su propio padre.')]);
            }
            $descendantIds = $item->getAllDescendantIds();
            if (in_array($parentId, $descendantIds)) {
                return back()->withErrors(['parent_id' => __('No se puede seleccionar una subpágina como página superior.')]);
            }
        }

        $oldTitle = $item->title;
        // A page keeps its language: its version in another language is another page
        $item->fill(Arr::except($data, [...self::RELATION_FIELDS, 'lang_id']));
        $item->save();

        $item->tags()->sync($data['tag_ids'] ?? []);
        $this->syncMenus($request, $item, $data);
        if ($oldTitle !== $item->title) {
            PageMenus::followTitle($item, $oldTitle);
        }

        // Tag counts change with the pivot sync, which fires no model events
        FrontCache::flush();

        $item->recordSave($request->user()?->id);

        if ($request->boolean('stay')) {
            return redirect()->route('pages.edit', $item->id)->with('success', __('Página actualizada.'));
        }

        $args = [
            'lang_id' => $this->langId(),
            'parent_id' => null,
        ];

        return redirect()->route('pages.index', $args)->with('success', __('Página actualizada.'));
    }

    /**
     * Move the page to the trash.
     */
    public function destroy($id, Request $request): RedirectResponse
    {
        $item = CmsPage::findOrFail($id);
        $this->guardBulkAction('trash', $item->newCollection([$item]));
        $item->delete();

        return redirect('admin/pages')->with('success', __('Página eliminada.'));
    }

    /**
     * Apply a bulk action (publish, draft, trash, restore, force_delete) to the selected pages.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $this->applyBulkAction($request, CmsPage::class, 'pages');

        return back()->with('success', __('Acción aplicada a las páginas seleccionadas.'));
    }

    /**
     * Keep the page tree consistent: a page goes to the trash only with its subpages,
     * and comes back only after its parent.
     *
     * @param  Collection<int, CmsPage>  $items
     */
    protected function guardBulkAction(string $action, Collection $items): void
    {
        $ids = $items->modelKeys();

        if ($action === 'trash') {
            $blocked = $items->filter(fn (CmsPage $item): bool => CmsPage::where('parent_id', $item->id)->whereKeyNot($ids)->exists());
            if ($blocked->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'ids' => __('No se puede mover a la papelera una página con subpáginas: :titles. Mueve o elimina primero sus subpáginas, o selecciónalas también.', ['titles' => $blocked->pluck('title')->implode(', ')]),
                ]);
            }
        }

        if ($action === 'restore') {
            $blocked = $items->filter(fn (CmsPage $item): bool => $item->parent_id
                && ! in_array($item->parent_id, $ids)
                && CmsPage::onlyTrashed()->whereKey($item->parent_id)->exists());
            if ($blocked->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'ids' => __('Restaura primero la página superior de: :titles.', ['titles' => $blocked->pluck('title')->implode(', ')]),
                ]);
            }

            $taken = $items->filter(fn (CmsPage $item): bool => $item->schema?->isUnique()
                && Locales::scope(CmsPage::where('schema_id', $item->schema_id), Locales::forContent($item->lang_id)?->id)->exists());
            if ($taken->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'ids' => __('La plantilla única ya está asignada a otra página: :titles.', ['titles' => $taken->pluck('title')->implode(', ')]),
                ]);
            }
        }
    }

    public function sort(Request $request)
    {
        $pages = $request->get('pages', $request->get('articles', []));
        foreach ($pages as $index => $page) {
            CmsPage::where('id', $page['id'])->update(['position' => $index]);
        }
        FrontCache::flush();

        return response()->json(['status' => 'success']);
    }

    /**
     * The page templates for the editor, each with the field groups (custom fields) behind it,
     * plus the flat list of those field groups. A single-use template already taken by
     * another page carries that page in "used_by".
     *
     * @return array{templates: Collection<int, array<string, mixed>>, schemas: Collection<int, CmsCustomField>}
     */
    protected function templateOptions(?CmsPage $item = null): array
    {
        CmsCustomField::ensureTemplateDefaults();

        $schemas = CmsCustomField::where('active', true)
            // Keep the page's own field group listed even if it was deactivated
            ->when($item?->schema_id, fn ($query) => $query->orWhere('id', $item->schema_id))
            ->orderBy('position')
            ->get()
            ->each(fn (CmsCustomField $schema) => $schema->unique = $schema->isUnique());

        $templates = collect(CmsCustomField::pageTemplates());
        $current = $item?->schema;
        if ($current && ! $templates->contains('value', (string) $current->front_view)) {
            $templates->push(['name' => $current->name, 'value' => (string) $current->front_view, 'file' => basename((string) $current->front_view).'.tsx', 'unique' => false]);
        }

        $templates = $templates->map(function (array $template) use ($schemas, $item): array {
            $usedBy = $template['unique']
                ? CmsPage::whereHas('schema', fn ($query) => $query->where('front_view', $template['value']))
                    ->tap(fn ($query) => $this->inContentLanguage($query))
                    ->when($item, fn ($query) => $query->whereKeyNot($item->id))
                    ->first(['id', 'title'])
                : null;

            return [
                ...$template,
                'used_by' => $usedBy?->only(['id', 'title']),
                'schema_ids' => $schemas->filter(fn (CmsCustomField $schema): bool => (string) $schema->front_view === $template['value'])->pluck('id')->values()->all(),
            ];
        })->values();

        return ['templates' => $templates, 'schemas' => $schemas];
    }

    /**
     * Apply the editor's "Menús" choices. Only users who can manage menus change them;
     * for anyone else the page keeps its current menu items.
     *
     * @param  array<string, mixed>  $data
     */
    protected function syncMenus(Request $request, CmsPage $page, array $data): void
    {
        if (empty($data['menus_managed']) || ! $request->user()?->hasAdminPermission('menus', AdmAction::MANAGE)) {
            return;
        }

        PageMenus::sync($page, $data['menu_ids'] ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatedData(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'schema_id' => ['nullable', 'integer', CmsCustomField::existsRule()],
            'parent_id' => 'nullable|integer|exists:cms_pages,id',
            'lang_id' => 'nullable|integer|exists:cms_langs,id',
            'content' => 'nullable|string',
            'blocks' => 'nullable|array|max:'.BlockRegistry::MAX_BLOCKS,
            'blocks.*' => 'array',
            'excerpt' => 'nullable|string',
            'featured_image' => 'nullable|string|max:2048',
            'status' => 'nullable|string|in:draft,published',
            'published_at' => 'nullable|date',
            'metadata' => 'nullable|array',
            'slug' => 'nullable|string|max:500',
            'active' => 'nullable|boolean',
            'menu_ids' => 'nullable|array',
            'menu_ids.*' => 'integer|exists:cms_menus,id',
            // Sent by the editor so an empty selection (not sent as a field) still means "no menus"
            'menus_managed' => 'nullable|boolean',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => ['integer', CmsTag::existsRule()],
        ]);
    }

    /**
     * Flatten pages parent-first with their depth. Children are grouped once, so this is
     * linear in the number of pages instead of scanning the list for every node.
     */
    protected function buildTree($elements, $parentId, &$sorted, $depth = 0, $byParent = null)
    {
        $byParent ??= $elements->groupBy(fn ($page) => (string) $page->parent_id);

        foreach (($byParent->get((string) $parentId) ?? collect())->sortBy('position') as $child) {
            $child->depth = $depth;
            $sorted[] = $child;
            $this->buildTree($elements, $child->id, $sorted, $depth + 1, $byParent);
        }
    }
}
