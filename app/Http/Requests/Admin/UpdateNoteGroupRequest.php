<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesNoteGroup;
use App\Models\NoteGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Renames and/or recolours a group: the name is always sent, the colour is optional.
 */
class UpdateNoteGroupRequest extends FormRequest
{
    use ValidatesNoteGroup;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('noteGroup')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var NoteGroup $group */
        $group = $this->route('noteGroup');

        return $this->noteGroupRules($group);
    }
}
