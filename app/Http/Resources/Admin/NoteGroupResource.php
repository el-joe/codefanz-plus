<?php

namespace App\Http\Resources\Admin;

use App\Models\NoteGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A note group as the notes page and its manage-groups dialog need it. notes_count (present only when loaded) counts
 * the non-trashed notes in the group; a note in several groups counts once in each.
 *
 * @mixin NoteGroup
 */
class NoteGroupResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, color: string, color_label: string, position: int, notes_count?: int, urls: array{update: string, destroy: string}}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color->value,
            'color_label' => $this->color->label(),
            'position' => $this->position,
            'notes_count' => $this->whenCounted('notes'),
            'urls' => [
                'update' => route('admin.note-groups.update', $this->id),
                'destroy' => route('admin.note-groups.destroy', $this->id),
            ],
        ];
    }
}
