<?php

namespace App\Http\Requests\Admin;

use App\Enums\AiProviderName;
use App\Enums\Permission;
use App\Models\AiModel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adds a model to the failover chain, or edits one row of it (switch, priority, structured-output flag, caps).
 * The provider and model id are fixed once created.
 */
class SaveAiModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_enabled' => $this->boolean('is_enabled'),
            'supports_json_schema' => $this->boolean('supports_json_schema'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $model = $this->route('aiModel');
        $creating = ! $model instanceof AiModel;

        return [
            'provider' => $creating ? ['required', Rule::enum(AiProviderName::class)] : ['prohibited'],
            'model' => $creating
                ? ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/@-]+$/', Rule::unique('ai_models', 'model')->where('provider', $this->input('provider'))]
                : ['prohibited'],
            'label' => ['nullable', 'string', 'max:100'],
            'is_enabled' => ['boolean'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'supports_json_schema' => ['boolean'],
            'context_window' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'max_output_tokens' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'rpm_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'daily_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
        ];
    }
}
