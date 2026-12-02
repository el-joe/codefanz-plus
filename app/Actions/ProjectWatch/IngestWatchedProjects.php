<?php

namespace App\Actions\ProjectWatch;

use App\Enums\WatchedProjectStatus;
use App\Jobs\ProcessNewWatchedProjects;
use App\Models\WatchedProject;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Stores a batch of projects pushed by the Mostaql watcher. Idempotent: projects are upserted by their Mostaql id, so
 * a retried delivery only refreshes the listing fields (bids, budget, text) of projects we already have and never
 * notifies twice. New projects are queued for keyword scoring, AI analysis, email and the n8n event — as one job
 * (one combined email) when batching is on, otherwise one job per project.
 */
class IngestWatchedProjects
{
    public function __construct(private ProjectWatchSettings $settings) {}

    /**
     * @param  list<array<string, mixed>>  $projects  validated watcher payload items
     * @return array{received: int, created: list<int>, updated: list<int>}
     */
    public function handle(array $projects): array
    {
        $created = [];
        $updated = [];
        $newIds = [];

        foreach ($projects as $item) {
            $externalId = (int) $item['id'];
            $attributes = $this->attributes($item);

            $project = DB::transaction(function () use ($externalId, $attributes): array {
                $existing = WatchedProject::query()->where('source', 'mostaql')->where('external_id', $externalId)->lockForUpdate()->first();

                if ($existing !== null) {
                    // Keep what the watcher could not see this time (a listing-only delivery has no description).
                    $existing->fill(array_filter($attributes, fn ($value): bool => $value !== null && $value !== []))->save();

                    return [$existing, false];
                }

                return [WatchedProject::query()->create([...$attributes, 'source' => 'mostaql', 'external_id' => $externalId, 'status' => WatchedProjectStatus::New]), true];
            });

            [$model, $isNew] = $project;

            if ($isNew) {
                $created[] = $externalId;
                $newIds[] = $model->id;
            } else {
                $updated[] = $externalId;
            }
        }

        if ($newIds !== []) {
            $this->settings->recordHealth(['last_ingest_at' => now()->toIso8601String()]);

            foreach ($this->settings->batchEmails() ? [$newIds] : array_map(fn (int $id): array => [$id], $newIds) as $chunk) {
                ProcessNewWatchedProjects::dispatch($chunk)->afterCommit();
            }
        }

        return ['received' => count($projects), 'created' => $created, 'updated' => $updated];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function attributes(array $item): array
    {
        $budgetMin = isset($item['budget_min']) && is_numeric($item['budget_min']) ? (int) round((float) $item['budget_min']) : null;
        $budgetMax = isset($item['budget_max']) && is_numeric($item['budget_max']) ? (int) round((float) $item['budget_max']) : null;

        return [
            'url' => mb_substr((string) $item['url'], 0, 500),
            'title' => mb_substr(trim((string) $item['title']), 0, 255),
            'brief' => self::text($item['brief'] ?? null, 5000),
            'description' => self::text($item['description'] ?? null, 60000),
            'client_name' => self::text($item['client_name'] ?? null, 120),
            'category' => self::text($item['category'] ?? null, 120),
            'published_at' => $this->date($item['published_at'] ?? null),
            'bids_count' => isset($item['bids_count']) && is_numeric($item['bids_count']) ? min(65535, (int) $item['bids_count']) : null,
            'budget_min' => $budgetMin,
            'budget_max' => $budgetMax,
            'currency' => $budgetMin !== null || $budgetMax !== null ? strtoupper(mb_substr((string) ($item['currency'] ?? 'USD'), 0, 3)) : null,
            'duration' => self::text($item['duration'] ?? null, 60),
            'skills' => array_values(array_slice(array_filter(array_map(fn ($skill): string => mb_substr(trim((string) $skill), 0, 80), (array) ($item['skills'] ?? [])), 'filled'), 0, 30)) ?: null,
            'raw' => is_array($item['raw'] ?? null) ? $item['raw'] : null,
        ];
    }

    private static function text(mixed $value, int $max): ?string
    {
        $text = is_scalar($value) ? trim(strip_tags((string) $value)) : '';

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /**
     * Mostaql prints times like "2026-12-02 14:15:03" (UTC); ISO 8601 is accepted too.
     */
    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $date = Carbon::parse($value, 'UTC');
        } catch (Throwable) {
            return null;
        }

        return $date->isFuture() && $date->diffInHours(now(), true) > 24 ? null : $date;
    }
}
