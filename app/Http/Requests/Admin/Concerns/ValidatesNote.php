<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Models\NoteGroup;
use Illuminate\Validation\Rule;

/**
 * Shared rules for personal admin notes: a note needs a title or some content.
 * Strings arrive trimmed and blank strings as null (global TrimStrings / ConvertEmptyStringsToNull).
 *
 * Groups travel as `note_group_ids` (a list of the user's group ids). A no-JavaScript form sends a hidden
 * `note_group_ids` = "" before its `note_group_ids[]` checkboxes: with none ticked the field arrives as null, which
 * clears every group; ticked boxes override the hidden value with the array.
 */
trait ValidatesNote
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function noteRules(): array
    {
        return [
            'title' => ['nullable', 'required_without:content', 'string', 'max:160'],
            'content' => ['nullable', 'required_without:title', 'string', 'max:20000'],
            ...$this->noteGroupIdsRules('sometimes'),
            'is_pinned' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Up to 30 distinct ids of the signed-in user's own groups; null or an empty list means no group.
     *
     * @param  'sometimes'|'present'  $presence
     * @return array{note_group_ids: array<int, mixed>, 'note_group_ids.*': array<int, mixed>}
     */
    protected function noteGroupIdsRules(string $presence): array
    {
        return [
            'note_group_ids' => [$presence, 'nullable', 'array', 'max:'.NoteGroup::MAX_PER_USER],
            'note_group_ids.*' => ['integer', 'distinct', Rule::exists('note_groups', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    /**
     * The validated group ids, or null when the request did not send the field (leave the groups as they are).
     *
     * @return list<int>|null
     */
    public function noteGroupIds(): ?array
    {
        if (! $this->has('note_group_ids')) {
            return null;
        }

        return array_values(array_map('intval', $this->validated('note_group_ids') ?? []));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('Title'),
            'content' => __('Content'),
            'note_group_ids' => __('Groups'),
            'note_group_ids.*' => __('Group'),
            'is_pinned' => __('Pinned'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required_without' => __('Add a title or some content.'),
            'content.required_without' => __('Add a title or some content.'),
        ];
    }
}
