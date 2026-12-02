<?php

namespace App\Models;

use App\Enums\NoteColor;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A private note kept by one admin user. Never audited: the content is personal.
 */
#[Fillable(['title', 'content', 'note_group_id', 'is_pinned', 'pinned_at'])]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_pinned' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'pinned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<NoteGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(NoteGroup::class, 'note_group_id');
    }

    /**
     * The card colour: the group's colour, or the default for an ungrouped note.
     */
    public function effectiveColor(): NoteColor
    {
        return $this->group?->color ?? NoteColor::Default;
    }

    /**
     * Read-only alias of effectiveColor() so `$note->color` keeps working in views.
     *
     * @return Attribute<NoteColor, never>
     */
    protected function color(): Attribute
    {
        return Attribute::get(fn (): NoteColor => $this->effectiveColor());
    }

    /**
     * Matches the term in the title or content; LIKE wildcards in the term are matched literally.
     *
     * @param  Builder<Note>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $query) => $query->where('title', 'like', $like)->orWhere('content', 'like', $like));
    }

    /**
     * Pinned notes first (most recently pinned on top), then the most recently edited.
     *
     * @param  Builder<Note>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByDesc('is_pinned')->orderByDesc('pinned_at')->orderByDesc('updated_at')->orderByDesc('id');
    }

    /**
     * Pins or unpins the note, recording when it was pinned.
     */
    public function setPinned(bool $pinned): void
    {
        $this->forceFill([
            'is_pinned' => $pinned,
            'pinned_at' => $pinned ? ($this->is_pinned ? $this->pinned_at : now()) : null,
        ]);
    }
}
