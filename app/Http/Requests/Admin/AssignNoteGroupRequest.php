<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesNote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Moves a note into one of the owner's groups, or out of any group with a null note_group_id.
 */
class AssignNoteGroupRequest extends FormRequest
{
    use ValidatesNote;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('note')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'note_group_id' => ['present', ...$this->noteGroupIdRules()],
        ];
    }
}
