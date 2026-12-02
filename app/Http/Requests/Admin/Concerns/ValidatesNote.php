<?php

namespace App\Http\Requests\Admin\Concerns;

use Illuminate\Validation\Rule;

/**
 * Shared rules for personal admin notes: a note needs a title or some content.
 * Strings arrive trimmed and blank strings as null (global TrimStrings / ConvertEmptyStringsToNull).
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
            'note_group_id' => ['sometimes', ...$this->noteGroupIdRules()],
            'is_pinned' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The group must be one of the signed-in user's own; null leaves the note ungrouped.
     *
     * @return array<int, mixed>
     */
    protected function noteGroupIdRules(): array
    {
        return ['nullable', 'integer', Rule::exists('note_groups', 'id')->where('user_id', $this->user()->id)];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('Title'),
            'content' => __('Content'),
            'note_group_id' => __('Group'),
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
