<?php

namespace App\Services\ProjectWatch;

use App\Enums\ProjectWatchNotifyMode;
use App\Models\User;
use App\Services\Settings;
use Illuminate\Support\Str;

/**
 * Mostaql watch configuration (Admin → Mostaql watch → Settings, project_watch.manage), stored in the settings group
 * "project_watch": email recipients and language, notification mode and batching, include keywords with weights,
 * exclude keywords, minimum budget, the AI switch / threshold / skills brief, the proposal context and past proposals, the watcher's ingest secret (encrypted)
 * and the watcher health reported by its heartbeat.
 */
class ProjectWatchSettings
{
    public const GROUP = 'project_watch';

    /**
     * How many past proposals can be saved. Each has its own settings row: the value column is TEXT and Arabic is
     * stored escaped, so one row cannot hold them all.
     */
    public const PROPOSAL_EXAMPLE_SLOTS = 6;

    /**
     * Longest proposal instructions: Arabic is stored escaped (6 bytes a character) in a TEXT column.
     */
    public const PROPOSAL_CONTEXT_MAX = 8000;

    public function __construct(private Settings $settings) {}

    /**
     * Recipients from the settings page; the contact email (Settings → Contact) when none are set.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        $stored = array_values(array_filter((array) $this->settings->get(self::GROUP, 'recipients', []), fn ($email): bool => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false));

        if ($stored !== []) {
            return $stored;
        }

        $contact = $this->settings->get('contact', 'email');

        return is_string($contact) && filter_var($contact, FILTER_VALIDATE_EMAIL) !== false ? [$contact] : [];
    }

    /**
     * @return list<string>
     */
    public function storedRecipients(): array
    {
        return array_values((array) $this->settings->get(self::GROUP, 'recipients', []));
    }

    public function notifyMode(): ProjectWatchNotifyMode
    {
        return ProjectWatchNotifyMode::tryFrom((string) $this->settings->get(self::GROUP, 'notify_mode', '')) ?? ProjectWatchNotifyMode::Keywords;
    }

    /**
     * Combine the projects of one watcher delivery into a single email.
     */
    public function batchEmails(): bool
    {
        return (bool) $this->settings->get(self::GROUP, 'batch_emails', true);
    }

    public function emailLocale(): string
    {
        $locale = $this->settings->get(self::GROUP, 'email_locale', 'ar');

        return in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
    }

    /**
     * Include keywords and their weights (keyword score = sum of matched weights, capped at 100).
     *
     * @return array<string, int>
     */
    public function keywords(): array
    {
        $stored = $this->settings->get(self::GROUP, 'keywords');
        $keywords = is_array($stored) ? $stored : (array) config('codefanz.project_watch.default_keywords');

        return collect($keywords)
            ->mapWithKeys(fn ($weight, $term): array => [trim((string) $term) => max(1, min(100, (int) $weight))])
            ->filter(fn (int $weight, string $term): bool => $term !== '')
            ->all();
    }

    /**
     * @return list<string>
     */
    public function excludes(): array
    {
        $stored = $this->settings->get(self::GROUP, 'excludes');

        return array_values(array_filter(array_map(fn ($term): string => trim((string) $term), is_array($stored) ? $stored : (array) config('codefanz.project_watch.default_excludes')), 'filled'));
    }

    /**
     * Projects whose known budget maximum is below this (USD) do not count as matching. Null = no minimum.
     */
    public function minBudget(): ?int
    {
        $value = $this->settings->get(self::GROUP, 'min_budget');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * Keyword score at which a project counts as "matching my keywords".
     */
    public function matchScore(): int
    {
        return max(1, min(100, (int) $this->settings->get(self::GROUP, 'match_score', 20)));
    }

    public function aiEnabled(): bool
    {
        return (bool) $this->settings->get(self::GROUP, 'ai_enabled', true);
    }

    /**
     * Keyword score a new project needs before the AI analyses it automatically (0 = every non-excluded project).
     */
    public function aiThreshold(): int
    {
        return max(0, min(100, (int) $this->settings->get(self::GROUP, 'ai_threshold', 20)));
    }

    /**
     * What the AI is told about our skills and how we work.
     */
    public function aiInstructions(): string
    {
        $value = $this->settings->get(self::GROUP, 'ai_instructions');

        return is_string($value) && trim($value) !== '' ? trim($value) : (string) config('codefanz.project_watch.default_skills');
    }

    /**
     * The owner's instructions for writing proposals.
     */
    public function proposalContext(): string
    {
        return trim((string) $this->settings->get(self::GROUP, 'proposal_context', ''));
    }

    /**
     * Past proposals and templates the AI learns the writing style from.
     *
     * @return list<array{title: string, body: string}>
     */
    public function proposalExamples(): array
    {
        $examples = [];

        for ($slot = 1; $slot <= self::PROPOSAL_EXAMPLE_SLOTS; $slot++) {
            $stored = $this->settings->get(self::GROUP, 'proposal_example_'.$slot);

            if (is_array($stored) && filled($stored['body'] ?? null)) {
                $examples[] = ['title' => (string) ($stored['title'] ?? ''), 'body' => (string) $stored['body']];
            }
        }

        return $examples;
    }

    public function secret(): ?string
    {
        $value = $this->settings->get(self::GROUP, 'ingest_secret');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Generates (or rotates) the HMAC secret shared with the watcher.
     */
    public function rotateSecret(?User $user = null): string
    {
        $secret = 'mqw_'.Str::random(48);
        $this->settings->set(self::GROUP, 'ingest_secret', $secret, encrypted: true, user: $user);

        return $secret;
    }

    /**
     * @return array{last_ingest_at: string|null, last_heartbeat_at: string|null, last_error: string|null, last_error_at: string|null, status: string|null, version: string|null, mode: string|null, interval: int|null, last_cycle: array<string, mixed>}
     */
    public function health(): array
    {
        $stored = (array) $this->settings->get(self::GROUP, 'watcher_health', []);

        return [
            'last_ingest_at' => $stored['last_ingest_at'] ?? null,
            'last_heartbeat_at' => $stored['last_heartbeat_at'] ?? null,
            'last_error' => $stored['last_error'] ?? null,
            'last_error_at' => $stored['last_error_at'] ?? null,
            'status' => $stored['status'] ?? null,
            'version' => $stored['version'] ?? null,
            'mode' => $stored['mode'] ?? null,
            'interval' => isset($stored['interval']) ? (int) $stored['interval'] : null,
            'last_cycle' => (array) ($stored['last_cycle'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function recordHealth(array $changes): void
    {
        $this->settings->set(self::GROUP, 'watcher_health', [...$this->health(), ...$changes]);
    }

    public function watcherIsAlive(): bool
    {
        $last = $this->health()['last_heartbeat_at'];

        return $last !== null && now()->diffInMinutes($last, true) <= (int) config('codefanz.project_watch.watcher_stale_minutes', 10);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, User $user): void
    {
        foreach (['recipients', 'notify_mode', 'batch_emails', 'email_locale', 'keywords', 'excludes', 'min_budget', 'match_score', 'ai_enabled', 'ai_threshold', 'ai_instructions', 'proposal_context'] as $key) {
            if (array_key_exists($key, $data)) {
                $this->settings->set(self::GROUP, $key, $data[$key], user: $user);
            }
        }

        if (array_key_exists('proposal_examples', $data)) {
            for ($slot = 1; $slot <= self::PROPOSAL_EXAMPLE_SLOTS; $slot++) {
                $example = $data['proposal_examples'][$slot - 1] ?? null;

                if ($example === null) {
                    $this->settings->forget(self::GROUP, 'proposal_example_'.$slot);
                } else {
                    $this->settings->set(self::GROUP, 'proposal_example_'.$slot, $example, user: $user);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'recipients' => $this->storedRecipients(),
            'notify_mode' => $this->notifyMode()->value,
            'batch_emails' => $this->batchEmails(),
            'email_locale' => $this->emailLocale(),
            'keywords' => $this->keywords(),
            'excludes' => $this->excludes(),
            'min_budget' => $this->minBudget(),
            'match_score' => $this->matchScore(),
            'ai_enabled' => $this->aiEnabled(),
            'ai_threshold' => $this->aiThreshold(),
            'ai_instructions' => $this->aiInstructions(),
            'proposal_context' => $this->proposalContext(),
            'proposal_examples' => $this->proposalExamples(),
        ];
    }
}
