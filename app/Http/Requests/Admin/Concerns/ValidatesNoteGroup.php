<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Enums\NoteColor;
use App\Models\NoteGroup;
use Illuminate\Validation\Rule;

/**
 * Shared rules for note groups. Names are unique per user; the database collation makes that case-insensitive.
 * Strings arrive trimmed and blank strings as null (global TrimStrings / ConvertEmptyStringsToNull).
 */
trait ValidatesNoteGroup
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function noteGroupRules(?NoteGroup $ignore = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('note_groups', 'name')->where('user_id', $this->user()->id)->ignore($ignore),
            ],
            'color' => ['sometimes', 'required', Rule::enum(NoteColor::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('Name'),
            'color' => __('Color'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('You already have a group with this name.'),
        ];
    }
}
