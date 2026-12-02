<?php

namespace App\Http\Resources\Admin;

use App\Models\Note;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A personal note as the notes page script needs it for optimistic inline updates.
 * color is the effective card colour: the group's colour, or the default for an ungrouped note.
 *
 * @mixin Note
 */
class NoteResource extends JsonResource
{
    /**
     * @return array{id: int, title: ?string, content: ?string, color: string, color_label: string, group: array{id: int, name: string, color: string}|null, is_pinned: bool, pinned_at: ?string, updated_at: ?string, updated_human: ?string, deleted: bool, urls: array{edit: string, update: string, destroy: string, pin: string, group: string, restore: string}}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $this->content,
            'color' => $this->effectiveColor()->value,
            'color_label' => $this->effectiveColor()->label(),
            'group' => $this->group ? [
                'id' => $this->group->id,
                'name' => $this->group->name,
                'color' => $this->group->color->value,
            ] : null,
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
                'group' => route('admin.notes.group', $this->id),
                'restore' => route('admin.notes.restore', $this->id),
            ],
        ];
    }
}
