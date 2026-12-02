<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesNote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Replaces a note's groups with exactly the given ones; an empty list (or null) leaves it in no group.
 */
class SyncNoteGroupsRequest extends FormRequest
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
        return $this->noteGroupIdsRules('present');
    }
}
