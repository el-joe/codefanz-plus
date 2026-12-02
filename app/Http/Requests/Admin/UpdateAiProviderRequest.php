<?php

namespace App\Http\Requests\Admin;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One provider card: the switch, base URL (http/https; local services such as FreeLLMAPI and Ollama are expected),
 * timeout and the write-only API key (blank keeps the saved key, `clear_api_key` removes it).
 */
class UpdateAiProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_enabled' => $this->boolean('is_enabled'),
            'clear_api_key' => $this->boolean('clear_api_key'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_enabled' => ['boolean'],
            'base_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'timeout' => ['nullable', 'integer', 'min:1', 'max:600'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'clear_api_key' => ['boolean'],
        ];
    }

    /**
     * @return array{enabled: bool, base_url: string|null, timeout: int|null}
     */
    public function providerSettings(): array
    {
        return [
            'enabled' => $this->boolean('is_enabled'),
            'base_url' => $this->validated('base_url'),
            'timeout' => $this->filled('timeout') ? (int) $this->validated('timeout') : null,
        ];
    }
}
