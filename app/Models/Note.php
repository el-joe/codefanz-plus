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
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A private note kept by one admin user. Never audited: the content is personal.
 */
#[Fillable(['title', 'content', 'is_pinned', 'pinned_at'])]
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
     * The owner's groups this note is filed in, in the owner's group order (position, name, id).
     *
     * @return BelongsToMany<NoteGroup, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(NoteGroup::class)
            ->withTimestamps()
            ->orderBy('note_groups.position')
            ->orderBy('note_groups.name')
            ->orderBy('note_groups.id');
    }

    /**
     * The card colour: the colour of the note's first group (in group order), or the default for an ungrouped note.
     * Uses the loaded `groups` relation when present, so eager-load it for lists.
     */
    public function effectiveColor(): NoteColor
    {
        return $this->groups->first()?->color ?? NoteColor::Default;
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
