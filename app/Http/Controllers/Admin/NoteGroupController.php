<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReorderNoteGroupsRequest;
use App\Http\Requests\Admin\StoreNoteGroupRequest;
use App\Http\Requests\Admin\UpdateNoteGroupRequest;
use App\Http\Resources\Admin\NoteGroupResource;
use App\Models\NoteGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The signed-in user's note groups. {noteGroup} only resolves to the user's own groups (binding in
 * AppServiceProvider), so anyone else's group answers 404. Every write answers JSON when the request
 * expects it, otherwise redirects back with a toast.
 */
class NoteGroupController extends Controller
{
    /**
     * The user's groups in display order, with live (non-trashed) note counts.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', NoteGroup::class);

        $groups = $request->user()->noteGroups()->withCount('notes')->ordered()->get();

        return response()->json(['groups' => NoteGroupResource::collection($groups)->resolve($request)]);
    }

    /**
     * New groups go to the end of the user's list.
     */
    public function store(StoreNoteGroupRequest $request): JsonResponse|RedirectResponse
    {
        $groups = $request->user()->noteGroups();

        $group = $groups->create([
            'name' => $request->validated('name'),
            'color' => $request->validated('color', 'default'),
            'position' => (int) $groups->max('position') + 1,
        ]);

        return $this->respond($request, $group, __('Group created.'), 201);
    }

    public function update(UpdateNoteGroupRequest $request, NoteGroup $noteGroup): JsonResponse|RedirectResponse
    {
        $noteGroup->update($request->safe()->only(['name', 'color']));

        return $this->respond($request, $noteGroup, __('Group saved.'));
    }

    /**
     * Its notes stay, ungrouped (the foreign key nulls them).
     */
    public function destroy(Request $request, NoteGroup $noteGroup): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $noteGroup);

        $noteGroup->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Group deleted.'), 'id' => $noteGroup->id]);
        }

        return back()->with('toast', __('Group deleted.'));
    }

    /**
     * Stores the given order (first id gets position 0); groups left out keep their position.
     */
    public function reorder(ReorderNoteGroupsRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user): void {
            foreach (array_values($request->validated('ids')) as $position => $id) {
                $user->noteGroups()->whereKey($id)->update(['position' => $position]);
            }
        });

        if ($request->expectsJson()) {
            $groups = $user->noteGroups()->withCount('notes')->ordered()->get();

            return response()->json([
                'message' => __('Groups reordered.'),
                'groups' => NoteGroupResource::collection($groups)->resolve($request),
            ]);
        }

        return back()->with('toast', __('Groups reordered.'));
    }

    /**
     * JSON ({message, group}) for the notes page script; otherwise back to the previous page with a toast.
     */
    private function respond(Request $request, NoteGroup $group, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'group' => NoteGroupResource::make($group->loadCount('notes'))->resolve($request),
            ], $status);
        }

        return back()->with('toast', $message);
    }
}
