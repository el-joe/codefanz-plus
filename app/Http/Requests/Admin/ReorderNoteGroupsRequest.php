<?php

namespace App\Http\Requests\Admin;

use App\Models\NoteGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The signed-in user's group ids in their new order; ids of anyone else's groups are rejected.
 */
class ReorderNoteGroupsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', NoteGroup::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'max:'.NoteGroup::MAX_PER_USER],
            'ids.*' => ['integer', 'distinct', Rule::exists('note_groups', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['ids' => __('Groups'), 'ids.*' => __('Group')];
    }
}
