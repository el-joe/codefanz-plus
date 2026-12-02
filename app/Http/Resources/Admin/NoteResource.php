<?php

namespace App\Http\Resources\Admin;

use App\Models\Note;
use App\Models\NoteGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A personal note as the notes page script needs it for optimistic inline updates.
 * groups are the note's groups in the owner's order (position, name, id); color is the effective card colour: the
 * first group's colour, or the default for a note in no group. Eager-load `groups` when resolving many notes.
 * urls.attach_group / urls.detach_group contain the literal placeholder GROUP_PLACEHOLDER ("__GROUP__"): replace it
 * with a group id before calling them.
 *
 * @mixin Note
 */
class NoteResource extends JsonResource
{
    /**
     * Stands in for the group id in the attach_group / detach_group URL templates.
     */
    public const GROUP_PLACEHOLDER = '__GROUP__';

    /**
     * @return array{id: int, title: ?string, content: ?string, color: string, color_label: string, groups: list<array{id: int, name: string, color: string}>, is_pinned: bool, pinned_at: ?string, updated_at: ?string, updated_human: ?string, deleted: bool, urls: array{edit: string, update: string, destroy: string, pin: string, groups: string, attach_group: string, detach_group: string, restore: string}}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $this->content,
            'color' => $this->effectiveColor()->value,
            'color_label' => $this->effectiveColor()->label(),
            'groups' => $this->groups->map(fn (NoteGroup $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'color' => $group->color->value,
            ])->values()->all(),
            'is_pinned' => $this->is_pinned,
            'pinned_at' => $this->pinned_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_human' => $this->updated_at?->diffForHumans(),
            'deleted' => $this->trashed(),
            'urls' => [
                'edit' => route('admin.notes.edit', $this->id),
                'update' => route('admin.notes.update', $this->id),
                'destroy' => route('admin.notes.destroy', $this->id),
                'pin' => route('admin.notes.pin', $this->id),
                'groups' => route('admin.notes.groups', $this->id),
                'attach_group' => route('admin.notes.groups.attach', [$this->id, self::GROUP_PLACEHOLDER]),
                'detach_group' => route('admin.notes.groups.detach', [$this->id, self::GROUP_PLACEHOLDER]),
                'restore' => route('admin.notes.restore', $this->id),
            ],
        ];
    }
}
