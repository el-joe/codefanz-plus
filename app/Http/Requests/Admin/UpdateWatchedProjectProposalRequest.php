<?php

namespace App\Http\Requests\Admin;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWatchedProjectProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::ProjectWatchManage->value) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'proposal' => ['required', 'string', 'max:10000'],
            'proposal_locale' => ['required', 'string', Rule::in(['ar', 'en'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['proposal' => __('Proposal text')];
    }
}
