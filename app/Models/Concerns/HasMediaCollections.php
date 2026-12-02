<?php

namespace App\Models\Concerns;

use App\Models\Language;
use App\Models\Media;
use App\Models\Mediable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Attach library media to a model through the `mediables` pivot, grouped by collection (cover, gallery…).
 *
 * Every collection has a default set (pivot locale null) used for all languages. A language may have its own
 * set (pivot locale "ar"…) that replaces the default for that language only; when it is empty the default shows.
 *
 * @mixin Model
 */
trait HasMediaCollections
{
    /**
     * Media of a collection for one locale set: the default set when $locale is null.
     *
     * @return MorphToMany<Media, $this>
     */
    public function mediaIn(string $collection, ?string $locale = null): MorphToMany
    {
        $relation = $this->morphToMany(Media::class, 'mediable', 'mediables')
            ->wherePivot('collection', $collection)
            ->withPivot(['collection', 'locale', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order');

        return $locale === null ? $relation->wherePivotNull('locale') : $relation->wherePivot('locale', $locale);
    }

    /**
     * Default set plus the current locale's set of a collection; resolve with mediaForLocale().
     *
     * @return MorphToMany<Media, $this>
     */
    public function localizedMediaIn(string $collection): MorphToMany
    {
        $locale = app()->getLocale();

        return $this->morphToMany(Media::class, 'mediable', 'mediables')
            ->wherePivot('collection', $collection)
            ->where(fn (Builder $query) => $query->whereNull('mediables.locale')->orWhere('mediables.locale', $locale))
            ->withPivot(['collection', 'locale', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }

    /**
     * Every language-specific attachment of the model, across collections (for the admin forms).
     *
     * @return MorphToMany<Media, $this>
     */
    public function localeMedia(): MorphToMany
    {
        return $this->morphToMany(Media::class, 'mediable', 'mediables')
            ->wherePivotNotNull('locale')
            ->withPivot(['collection', 'locale', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }

    /**
     * The locale's own media when it has any, otherwise the default set.
     *
     * @param  Collection<int, Media>  $media  rows loaded through localizedMediaIn()
     * @return Collection<int, Media>
     */
    public static function mediaForLocale(Collection $media, ?string $locale = null): Collection
    {
        $locale ??= app()->getLocale();
        $own = $media->filter(fn (Media $item): bool => $item->pivot?->locale === $locale);

        return ($own->isNotEmpty() ? $own : $media->filter(fn (Media $item): bool => $item->pivot?->locale === null))->values();
    }

    /**
     * Resolve a collection for the current locale: uses the localized relation when it was eager loaded,
     * otherwise the default relation (admin screens, code that only loads the default set).
     *
     * @return Collection<int, Media>
     */
    protected function resolveLocalizedMedia(string $localizedRelation, string $defaultRelation): Collection
    {
        return $this->relationLoaded($localizedRelation)
            ? self::mediaForLocale($this->getRelation($localizedRelation))
            : $this->getAttribute($defaultRelation);
    }

    /**
     * Ids of a collection's language-specific media, keyed by locale (requires localeMedia loaded).
     *
     * @return array<string, list<int>>
     */
    public function localeMediaIds(string $collection): array
    {
        return $this->localeMedia
            ->filter(fn (Media $item): bool => $item->pivot->collection === $collection)
            ->groupBy(fn (Media $item): string => $item->pivot->locale)
            ->map(fn ($items): array => $items->pluck('id')->map(fn ($id): int => (int) $id)->values()->all())
            ->all();
    }

    /**
     * Language-specific media ids per collection and locale, read from the database (audit snapshots).
     *
     * @return array<string, array<string, list<int>>>
     */
    public function localeMediaSnapshot(): array
    {
        $snapshot = [];

        Mediable::query()
            ->where('mediable_type', $this->getMorphClass())
            ->where('mediable_id', $this->getKey())
            ->whereNotNull('locale')
            ->orderBy('sort_order')
            ->get(['media_id', 'collection', 'locale'])
            ->each(function (Mediable $row) use (&$snapshot): void {
                $snapshot[$row->collection][$row->locale][] = (int) $row->media_id;
            });

        return $snapshot;
    }

    /**
     * Replace the media of a collection with the given ids (in order). A null locale is the default set.
     *
     * @param  list<int>  $mediaIds
     */
    public function syncMediaCollection(string $collection, array $mediaIds, ?string $locale = null): void
    {
        $owned = fn () => Mediable::query()
            ->where('mediable_type', $this->getMorphClass())
            ->where('mediable_id', $this->getKey())
            ->where('collection', $collection)
            ->when($locale === null, fn (Builder $query) => $query->whereNull('locale'), fn (Builder $query) => $query->where('locale', $locale));

        $owned()->whereNotIn('media_id', $mediaIds)->delete();

        foreach (array_values($mediaIds) as $position => $mediaId) {
            Mediable::query()->updateOrCreate(
                ['media_id' => $mediaId, 'mediable_type' => $this->getMorphClass(), 'mediable_id' => $this->getKey(), 'collection' => $collection, 'locale' => $locale],
                ['sort_order' => $position],
            );
        }
    }

    /**
     * Replace the language-specific sets of a collection. Languages missing from $mediaIdsByLocale lose their set;
     * the default language never gets one (its images are the default set).
     *
     * @param  array<string, list<int>|int|null>  $mediaIdsByLocale
     */
    public function syncLocaleMediaCollections(string $collection, array $mediaIdsByLocale): void
    {
        $locales = Language::alternates()->keys();

        Mediable::query()
            ->where('mediable_type', $this->getMorphClass())
            ->where('mediable_id', $this->getKey())
            ->where('collection', $collection)
            ->whereNotNull('locale')
            ->whereNotIn('locale', $locales->all())
            ->delete();

        foreach ($locales as $locale) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($mediaIdsByLocale[$locale] ?? [])))));
            $this->syncMediaCollection($collection, $ids, $locale);
        }
    }
}
