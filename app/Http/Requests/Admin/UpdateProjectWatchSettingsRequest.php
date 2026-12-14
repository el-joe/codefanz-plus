<?php

namespace App\Http\Requests\Admin;

use App\Enums\Permission;
use App\Enums\ProjectWatchNotifyMode;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Mostaql watch → Settings. Recipients are a comma or line separated list; include keywords are one per line as
 * "keyword" or "keyword: weight" (1–100, default 10), one per line or comma separated; exclude keywords are comma or line separated.
 */
class UpdateProjectWatchSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::ProjectWatchManage->value) ?? false;
    }

    /**
     * A textarea submits line breaks as two characters while its maxlength counts one.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('proposal_context'))) {
            $this->merge(['proposal_context' => str_replace("\r\n", "\n", $this->input('proposal_context'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'recipients' => ['nullable', 'string', 'max:2000'],
            'email_locale' => ['required', Rule::in(['ar', 'en'])],
            'notify_mode' => ['required', Rule::enum(ProjectWatchNotifyMode::class)],
            'batch_emails' => ['boolean'],
            'keywords' => ['nullable', 'string', 'max:5000'],
            'excludes' => ['nullable', 'string', 'max:2000'],
            'min_budget' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'match_score' => ['required', 'integer', 'min:1', 'max:100'],
            'ai_enabled' => ['boolean'],
            'ai_threshold' => ['required', 'integer', 'min:0', 'max:100'],
            'ai_instructions' => ['nullable', 'string', 'max:2000'],
            'proposal_context' => ['nullable', 'string', 'max:'.ProjectWatchSettings::PROPOSAL_CONTEXT_MAX],
            'proposal_examples' => ['array', 'max:'.ProjectWatchSettings::PROPOSAL_EXAMPLE_SLOTS],
            'proposal_examples.*.title' => ['nullable', 'string', 'max:120'],
            'proposal_examples.*.body' => ['nullable', 'string', 'max:3000'],
            'firebase' => ['array'],
            'firebase.api_key' => ['nullable', 'string', 'max:200'],
            'firebase.project_id' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/'],
            'firebase.sender_id' => ['nullable', 'string', 'max:50'],
            'firebase.app_id' => ['nullable', 'string', 'max:200'],
            'firebase.vapid_key' => ['nullable', 'string', 'max:200'],
            'firebase.service_account_json' => ['nullable', 'string', 'max:10000', 'json'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'recipients' => __('Notification emails'),
            'keywords' => __('Include keywords'),
            'excludes' => __('Exclude keywords'),
            'min_budget' => __('Minimum budget (USD)'),
            'match_score' => __('Keyword score that counts as a match'),
            'ai_threshold' => __('AI threshold'),
            'ai_instructions' => __('About your skills (for the AI)'),
            'proposal_context' => __('Proposal instructions'),
            'proposal_examples.*.title' => __('Name'),
            'proposal_examples.*.body' => __('Proposal text'),
            'firebase.api_key' => __('API key'),
            'firebase.project_id' => __('Project ID'),
            'firebase.sender_id' => __('Messaging sender ID'),
            'firebase.app_id' => __('App ID'),
            'firebase.vapid_key' => __('Web push certificate (VAPID key)'),
            'firebase.service_account_json' => __('Service account JSON'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->recipientList() as $email) {
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $validator->errors()->add('recipients', __(':email is not a valid email address.', ['email' => $email]));
                }
            }

            $serviceAccount = json_decode((string) $this->input('firebase.service_account_json'), true);

            if (filled($this->input('firebase.service_account_json')) && (! is_string($serviceAccount['client_email'] ?? null) || ! str_contains((string) ($serviceAccount['private_key'] ?? ''), 'PRIVATE KEY'))) {
                $validator->errors()->add('firebase.service_account_json', __('Paste the whole JSON key file downloaded from Firebase (it has client_email and private_key).'));
            }

            if (count($this->recipientList()) > 20) {
                $validator->errors()->add('recipients', __('Enter at most 20 email addresses.'));
            }

            foreach (self::lines((string) $this->input('keywords')) as $line) {
                if (preg_match('/^(.+?)\s*[:=]\s*(\S+)$/u', $line, $match) === 1 && (! ctype_digit($match[2]) || (int) $match[2] < 1 || (int) $match[2] > 100)) {
                    $validator->errors()->add('keywords', __('The weight of “:keyword” must be a whole number from 1 to 100.', ['keyword' => $match[1]]));
                }
            }
        }];
    }

    /**
     * @return list<string>
     */
    public function recipientList(): array
    {
        return array_values(array_unique(array_map('strtolower', array_filter(array_map('trim', preg_split('/[\s,;،]+/u', (string) $this->input('recipients')) ?: []), 'filled'))));
    }

    /**
     * @return array<string, mixed>
     */
    public function settingsData(): array
    {
        $keywords = [];

        foreach (self::lines((string) $this->validated('keywords')) as $line) {
            if (preg_match('/^(.+?)\s*[:=]\s*(\d+)$/u', $line, $match) === 1) {
                $keywords[mb_strtolower(trim($match[1]))] = (int) $match[2];
            } else {
                $keywords[mb_strtolower($line)] = 10;
            }
        }

        $data = [
            'recipients' => $this->recipientList(),
            'email_locale' => $this->validated('email_locale'),
            'notify_mode' => $this->validated('notify_mode'),
            'batch_emails' => $this->boolean('batch_emails'),
            'keywords' => array_slice($keywords, 0, 200, true),
            'excludes' => array_slice(array_values(array_unique(array_map('mb_strtolower', array_filter(array_map('trim', preg_split('/[\n,،]+/u', (string) $this->validated('excludes')) ?: []), 'filled')))), 0, 200),
            'min_budget' => $this->validated('min_budget') !== null && (int) $this->validated('min_budget') > 0 ? (int) $this->validated('min_budget') : null,
            'match_score' => (int) $this->validated('match_score'),
            'ai_enabled' => $this->boolean('ai_enabled'),
            'ai_threshold' => (int) $this->validated('ai_threshold'),
            'ai_instructions' => trim((string) $this->validated('ai_instructions')),
        ];

        // A request without these fields keeps what is saved.
        if ($this->has('proposal_context')) {
            $data['proposal_context'] = trim((string) $this->validated('proposal_context'));
        }

        if ($this->has('proposal_examples')) {
            $data['proposal_examples'] = collect((array) $this->validated('proposal_examples'))
                ->filter(fn (array $example): bool => filled($example['body'] ?? null))
                ->map(fn (array $example): array => ['title' => trim((string) ($example['title'] ?? '')), 'body' => trim((string) $example['body'])])
                ->values()
                ->all();
        }

        return $data;
    }

    /**
     * Firebase keys; an empty service account field keeps the saved key.
     *
     * @return array<string, string|null>
     */
    public function firebaseData(): array
    {
        return (array) $this->validated('firebase', []);
    }

    /**
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,،]+/u', $text) ?: []), 'filled'));
    }
}
