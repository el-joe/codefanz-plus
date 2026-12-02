<?php

namespace App\Http\Requests\Admin;

use App\Enums\AiFeature;
use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Smart usage: per AI feature an on/off switch, preferred model, temperature (0–2) and output-token limit; globally
 * the response cache (minutes, 0 = off) and JSON repair.
 */
class UpdateAiRoutingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $features = (array) $this->input('features', []);

        foreach (AiFeature::cases() as $feature) {
            $features[$feature->value] = [...(array) ($features[$feature->value] ?? []), 'enabled' => filter_var($features[$feature->value]['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)];
        }

        $this->merge(['features' => $features, 'json_repair' => $this->boolean('json_repair')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'cache_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'json_repair' => ['boolean'],
        ];

        foreach (AiFeature::cases() as $feature) {
            $prefix = 'features.'.$feature->value.'.';
            $rules[$prefix.'enabled'] = ['boolean'];
            $rules[$prefix.'preferred_model_id'] = ['nullable', 'integer', 'exists:ai_models,id'];
            $rules[$prefix.'temperature'] = ['nullable', 'numeric', 'min:0', 'max:2'];
            $rules[$prefix.'max_tokens'] = ['nullable', 'integer', 'min:1', 'max:200000'];
        }

        return $rules;
    }

    /**
     * @return array{enabled: bool, preferred_model_id: int|null, temperature: float|null, max_tokens: int|null}
     */
    public function featureSettings(AiFeature $feature): array
    {
        $values = (array) $this->validated('features.'.$feature->value, []);

        return [
            'enabled' => (bool) ($values['enabled'] ?? false),
            'preferred_model_id' => filled($values['preferred_model_id'] ?? null) ? (int) $values['preferred_model_id'] : null,
            'temperature' => filled($values['temperature'] ?? null) ? round((float) $values['temperature'], 2) : null,
            'max_tokens' => filled($values['max_tokens'] ?? null) ? (int) $values['max_tokens'] : null,
        ];
    }
}
