<?php

namespace App\Models;

use App\Enums\AiVerdict;
use App\Enums\WatchedProjectStatus;
use Database\Factories\WatchedProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A project collected from Mostaql by the watcher (tools/mostaql-watcher). The listing text is untrusted third-party
 * content: it is shown as plain text and only ever sent to the AI inside the user message.
 */
#[Fillable([
    'source', 'external_id', 'url', 'title', 'brief', 'description', 'client_name', 'category', 'published_at', 'bids_count',
    'budget_min', 'budget_max', 'currency', 'duration', 'skills', 'status', 'keyword_score', 'keyword_matches', 'is_excluded',
    'ai_score', 'ai_verdict', 'ai_summary', 'ai_reasons', 'ai_risks', 'ai_suggested_bid', 'ai_estimated_days', 'ai_model',
    'ai_error', 'ai_analyzed_at', 'proposal', 'proposal_locale', 'proposal_flags', 'proposal_updated_at', 'notified_at',
    'lead_id', 'status_changed_by', 'raw',
])]
class WatchedProject extends Model
{
    /** @use HasFactory<WatchedProjectFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'published_at' => 'datetime',
            'bids_count' => 'integer',
            'budget_min' => 'integer',
            'budget_max' => 'integer',
            'skills' => 'array',
            'status' => WatchedProjectStatus::class,
            'keyword_score' => 'integer',
            'keyword_matches' => 'array',
            'is_excluded' => 'boolean',
            'ai_score' => 'integer',
            'ai_verdict' => AiVerdict::class,
            'ai_reasons' => 'array',
            'ai_risks' => 'array',
            'ai_suggested_bid' => 'integer',
            'ai_estimated_days' => 'integer',
            'ai_analyzed_at' => 'datetime',
            'proposal_flags' => 'array',
            'proposal_updated_at' => 'datetime',
            'notified_at' => 'datetime',
            'raw' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $inner) => $inner->where('title', 'like', $like)->orWhere('brief', 'like', $like)->orWhere('description', 'like', $like));
    }

    /**
     * @return list<string>
     */
    public function skillList(): array
    {
        return array_values(array_filter(array_map(fn ($skill): string => trim((string) $skill), (array) $this->skills), 'filled'));
    }

    /**
     * The fullest text we have: the detail-page description, else the listing brief.
     */
    public function bodyText(): string
    {
        return (string) ($this->description ?: $this->brief);
    }

    /**
     * "$250 – $500", "$100" or null when the budget is unknown.
     */
    public function budgetLabel(): ?string
    {
        if ($this->budget_min === null && $this->budget_max === null) {
            return null;
        }

        $symbol = ($this->currency ?? 'USD') === 'USD' ? '$' : $this->currency.' ';
        $min = $this->budget_min ?? $this->budget_max;
        $max = $this->budget_max ?? $this->budget_min;

        return $min === $max ? $symbol.number_format((int) $min) : $symbol.number_format((int) $min).' – '.$symbol.number_format((int) $max);
    }

    public function isNotified(): bool
    {
        return $this->notified_at !== null;
    }
}
