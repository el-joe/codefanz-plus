<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesNoteGroup;
use App\Models\NoteGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreNoteGroupRequest extends FormRequest
{
    use ValidatesNoteGroup;

    public function authorize(): bool
    {
        return $this->user()?->can('create', NoteGroup::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->noteGroupRules();
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->rejectOverLimit($validator)];
    }

    /**
     * A user keeps at most NoteGroup::MAX_PER_USER groups.
     */
    private function rejectOverLimit(Validator $validator): void
    {
        if ($this->user()->noteGroups()->count() >= NoteGroup::MAX_PER_USER) {
            $validator->errors()->add('name', __('You can keep up to :count groups. Delete one to add another.', ['count' => NoteGroup::MAX_PER_USER]));
        }
    }
}
