<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NoteColor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreNoteRequest;
use App\Http\Requests\Admin\SyncNoteGroupsRequest;
use App\Http\Requests\Admin\UpdateNoteRequest;
use App\Http\Resources\Admin\NoteResource;
use App\Models\Note;
use App\Models\NoteGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Personal notes. {note}, {trashedNote} and {noteGroup} only resolve to the signed-in user's own records
 * (bindings in AppServiceProvider), so anyone else's note or group answers 404. A note may sit in many groups.
 * Every write answers JSON when the request expects it, otherwise redirects with a toast.
 */
class NoteController extends Controller
{
    /**
     * Filters: `q` searches title and content; `group` is one of the user's group ids (notes in that group, whatever
     * other groups they are in), or `none` for notes in no group (an unknown or foreign id is ignored).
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
            ->with('groups')
            ->search($search)
            ->when($group, fn (Builder $query, NoteGroup $group) => $query->whereHas('groups', fn (Builder $groups) => $groups->whereKey($group->id)))
            ->when($ungroupedOnly, fn (Builder $query) => $query->doesntHave('groups'));

        return view('admin.notes.index', [
            'pinned' => $query()->where('is_pinned', true)->ordered()->get(),
            'notes' => $query()->where('is_pinned', false)->ordered()->paginate(30)->withQueryString(),
            'search' => $search,
            'groups' => $user->noteGroups()->withCount('notes')->ordered()->get(),
            'group' => $group,
            'ungroupedOnly' => $ungroupedOnly,
            'ungroupedCount' => $user->notes()->doesntHave('groups')->count(),
            'colors' => NoteColor::cases(),
        ]);
    }

    public function store(StoreNoteRequest $request): JsonResponse|RedirectResponse
    {
        $note = new Note([
            'title' => $request->validated('title'),
            'content' => $request->validated('content'),
        ]);
        $note->setPinned($request->boolean('is_pinned'));

        DB::transaction(function () use ($request, $note): void {
            $request->user()->notes()->save($note);
            $note->groups()->sync($request->noteGroupIds() ?? []);
        });

        return $this->respond($request, $note, __('Note saved.'), 201);
    }

    public function edit(Request $request, Note $note): View
    {
        Gate::authorize('update', $note);

        return view('admin.notes.edit', [
            'note' => $note->load('groups'),
            'groups' => $request->user()->noteGroups()->ordered()->get(),
            'colors' => NoteColor::cases(),
        ]);
    }

    /**
     * Groups change only when `note_group_ids` is sent: a list replaces them, an empty list or null clears them.
     */
    public function update(UpdateNoteRequest $request, Note $note): JsonResponse|RedirectResponse
    {
        $note->fill($request->safe()->only(['title', 'content']));

        if ($request->has('is_pinned')) {
            $note->setPinned($request->boolean('is_pinned'));
        }

        DB::transaction(function () use ($request, $note): void {
            $note->save();

            if (($groupIds = $request->noteGroupIds()) !== null) {
                $note->groups()->sync($groupIds);
            }
        });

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

    /**
     * Replaces the note's groups with exactly the given ones.
     */
    public function syncGroups(SyncNoteGroupsRequest $request, Note $note): JsonResponse|RedirectResponse
    {
        $note->groups()->sync($request->noteGroupIds() ?? []);

        return $this->respond($request, $note, __('Note groups updated.'));
    }

    /**
     * Adds the note to one group; adding it again changes nothing.
     */
    public function attachGroup(Request $request, Note $note, NoteGroup $noteGroup): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $note);

        $note->groups()->syncWithoutDetaching([$noteGroup->id]);

        return $this->respond($request, $note, __('Added to :group.', ['group' => $noteGroup->name]));
    }

    /**
     * Removes the note from one group; removing it from a group it is not in changes nothing (still 200).
     */
    public function detachGroup(Request $request, Note $note, NoteGroup $noteGroup): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $note);

        $note->groups()->detach($noteGroup->id);

        return $this->respond($request, $note, __('Removed from :group.', ['group' => $noteGroup->name]));
    }

    public function destroy(Request $request, Note $note): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $note);

        $note->delete();
        $restoreUrl = route('admin.notes.restore', $note->id);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('Note deleted.'),
                'note' => NoteResource::make($note->load('groups'))->resolve($request),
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
                'note' => NoteResource::make($note->load('groups'))->resolve($request),
            ], $status);
        }

        return back()->with('toast', $message);
    }
}
