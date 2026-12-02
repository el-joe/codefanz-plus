<?php

namespace App\Models;

use App\Enums\NoteColor;
use Database\Factories\NoteGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A user-managed group of personal admin notes. A note may sit in many groups; its card colour is the colour of
 * its first group in the owner's order.
 */
#[Fillable(['name', 'color', 'position'])]
class NoteGroup extends Model
{
    /** @use HasFactory<NoteGroupFactory> */
    use HasFactory;

    /**
     * Most groups one user may keep.
     */
    public const MAX_PER_USER = 30;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'color' => 'default',
        'position' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color' => NoteColor::class,
            'position' => 'integer',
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
     * @return BelongsToMany<Note, $this>
     */
    public function notes(): BelongsToMany
    {
        return $this->belongsToMany(Note::class)->withTimestamps();
    }

    /**
     * By the user's chosen position, then alphabetically.
     *
     * @param  Builder<NoteGroup>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name')->orderBy('id');
    }
}
