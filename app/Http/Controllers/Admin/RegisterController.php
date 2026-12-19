<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CmsForm;
use App\Models\CmsFormField;
use App\Models\CmsRegister;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    /** The field types whose picked option is a message's subject */
    private const SUBJECT_TYPES = ['radio', 'select'];

    /**
     * List all received form submissions.
     */
    public function index(Request $request): Response
    {
        $s = $request->get('s');
        $formId = $request->get('form_id');
        $reviewed = $request->get('reviewed');
        $subject = $request->get('subject');

        $items = CmsRegister::with(['form', 'fields.field'])
            ->where(function ($query) use ($s): void {
                if (! empty($s)) {
                    $query->where('name', 'LIKE', '%'.str_replace(' ', '%', $s).'%')
                        ->orWhere('email', 'LIKE', '%'.str_replace(' ', '%', $s).'%');
                }
            })
            ->when($formId, fn ($q) => $q->where('form_id', $formId))
            ->when($reviewed !== null && $reviewed !== '', fn ($q) => $q->where('review', (bool) $reviewed))
            ->when(filled($subject), fn ($q) => $q->whereHas('fields', fn ($f) => $f
                ->where('value', $subject)
                ->whereHas('field', fn ($field) => $field->whereIn('type', self::SUBJECT_TYPES))))
            ->orderByDesc('id')
            ->paginate(20);

        $forms = CmsForm::orderBy('name')->get(['id', 'name']);

        // The subject of a form is its first single-choice field: its options feed the filter
        $subjects = $formId
            ? (CmsFormField::where('form_id', $formId)->whereIn('type', self::SUBJECT_TYPES)->orderBy('id')->first()?->options ?? [])
            : [];

        return Inertia::render('admin/registers/index', [
            'items' => $items,
            'forms' => $forms,
            'subjects' => array_values($subjects),
        ]);
    }

    /**
     * Show a single register in detail (read-only view).
     */
    public function show($id): Response
    {
        $item = CmsRegister::with(['form', 'fields.field'])->findOrFail($id);

        // Mark as reviewed automatically when opened
        if (! $item->review) {
            $item->review = true;
            $item->review_date = now();
            $item->save();
        }

        return Inertia::render('admin/registers/show', [
            'item' => $item,
        ]);
    }

    /**
     * Toggle the reviewed status of a register.
     */
    public function update($id, Request $request): RedirectResponse
    {
        $item = CmsRegister::findOrFail($id);
        $item->review = ! $item->review;
        $item->review_date = $item->review ? now() : null;
        $item->save();

        return back()->with('success', __('Mensaje actualizado.'));
    }

    /**
     * Delete a register submission.
     */
    public function destroy($id, Request $request): RedirectResponse
    {
        $item = CmsRegister::findOrFail($id);
        $item->delete();

        return redirect()->route('registers.index')->with('success', __('Mensaje eliminado.'));
    }

    // -----------------------------------------------------------------------
    // Stub out unused resource methods (no create/edit UI needed for registers)
    // -----------------------------------------------------------------------

    public function create(): Response
    {
        return Inertia::render('admin/registers/index');
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('registers.index');
    }

    public function edit($id): Response
    {
        return $this->show($id);
    }
}
