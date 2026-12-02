<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NoteColor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignNoteGroupRequest;
use App\Http\Requests\Admin\StoreNoteRequest;
use App\Http\Requests\Admin\UpdateNoteRequest;
use App\Http\Resources\Admin\NoteResource;
use App\Models\Note;
use App\Models\NoteGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Personal notes. {note} and {trashedNote} only resolve to the signed-in user's own notes
 * (bindings in AppServiceProvider), so anyone else's note answers 404.
 * Every write answers JSON when the request expects it, otherwise redirects with a toast.
 */
class NoteController extends Controller
{
    /**
     * Filters: `q` searches title and content; `group` is one of the user's group ids, or `none` for ungrouped notes
     * (an unknown or foreign id is ignored).
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Note::class);

        $user = $request->user();
        $search = mb_substr(trim($request->string('q')->toString()), 0, 200);
        $groupParam = $request->string('group')->toString();
        $ungroupedOnly = $groupParam === 'none';
        $group = ! $ungroupedOnly && ctype_digit($groupParam) ? $user->noteGroups()->whereKey($groupParam)->first() : null;

        $query = fn (): Builder => $user->notes()->getQuery()
            ->with('group')
            ->search($search)
            ->when($group, fn (Builder $query, NoteGroup $group) => $query->whereBelongsTo($group, 'group'))
            ->when($ungroupedOnly, fn (Builder $query) => $query->whereNull('note_group_id'));

        return view('admin.notes.index', [
            'pinned' => $query()->where('is_pinned', true)->ordered()->get(),
            'notes' => $query()->where('is_pinned', false)->ordered()->paginate(30)->withQueryString(),
            'search' => $search,
            'groups' => $user->noteGroups()->withCount('notes')->ordered()->get(),
            'group' => $group,
            'ungroupedOnly' => $ungroupedOnly,
            'colors' => NoteColor::cases(),
        ]);
    }

    public function store(StoreNoteRequest $request): JsonResponse|RedirectResponse
    {
        $note = new Note([
            'title' => $request->validated('title'),
            'content' => $request->validated('content'),
            'note_group_id' => $request->validated('note_group_id'),
        ]);
        $note->setPinned($request->boolean('is_pinned'));
        $request->user()->notes()->save($note);

        return $this->respond($request, $note, __('Note saved.'), 201);
    }

    public function edit(Request $request, Note $note): View
    {
        Gate::authorize('update', $note);

        return view('admin.notes.edit', [
            'note' => $note->load('group'),
            'groups' => $request->user()->noteGroups()->ordered()->get(),
            'colors' => NoteColor::cases(),
        ]);
    }

    public function update(UpdateNoteRequest $request, Note $note): JsonResponse|RedirectResponse
    {
        $note->fill($request->safe()->only(['title', 'content', 'note_group_id']));

        if ($request->has('is_pinned')) {
            $note->setPinned($request->boolean('is_pinned'));
        }

        $note->save();

        if ($request->expectsJson()) {
            return $this->respond($request, $note, __('Note saved.'));
        }

        return redirect()->route('admin.notes.index')->with('toast', __('Note saved.'));
    }

    public function togglePin(Request $request, Note $note): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $note);

        $note->setPinned(! $note->is_pinned);
        $note->save();

        return $this->respond($request, $note, $note->is_pinned ? __('Note pinned.') : __('Note unpinned.'));
    }

    public function updateGroup(AssignNoteGroupRequest $request, Note $note): JsonResponse|RedirectResponse
    {
        $note->update(['note_group_id' => $request->validated('note_group_id')]);

        return $this->respond($request, $note, __('Note moved.'));
    }

    public function destroy(Request $request, Note $note): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $note);

        $note->delete();
        $restoreUrl = route('admin.notes.restore', $note->id);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('Note deleted.'),
                'note' => NoteResource::make($note->load('group'))->resolve($request),
                'undo_url' => $restoreUrl,
            ]);
        }

        // Deleting from the no-JS edit page must not send the user back to a page that now answers 404.
        $index = route('admin.notes.index');
        $previous = url()->previous($index);
        $target = $previous === route('admin.notes.edit', $note->id) ? $index : $previous;

        return redirect()->to($target)->with('toast', __('Note deleted.'))->with('undo_url', $restoreUrl);
    }

    public function restore(Request $request, Note $trashedNote): JsonResponse|RedirectResponse
    {
        Gate::authorize('restore', $trashedNote);

        $trashedNote->restore();

        return $this->respond($request, $trashedNote, __('Note restored.'));
    }

    /**
     * JSON for the notes page script ({message, note}); otherwise back to the previous page with a toast.
     */
    private function respond(Request $request, Note $note, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'note' => NoteResource::make($note->load('group'))->resolve($request),
            ], $status);
        }

        return back()->with('toast', $message);
    }
}
