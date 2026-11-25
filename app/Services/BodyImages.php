<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;

/**
 * Rich-text bodies (articles, pages, services, careers) store a plain <img> pointing at one WebP variant. At render time
 * every image that belongs to the media library (data-media-id from the editor, or a /storage/media/{uuid}/ URL from
 * Markdown) becomes the shared <x-media.picture>: AVIF first, WebP fallback, srcset/sizes, intrinsic size, lazy and
 * async. Other images (external URLs) keep their markup but get lazy loading and async decoding.
 */
class BodyImages
{
    /** Article column width: 100vw on phones, at most ~720px on wide screens. */
    public const DEFAULT_SIZES = '(min-width: 64rem) 720px, calc(100vw - 2rem)';

    public function responsive(?string $html, string $sizes = self::DEFAULT_SIZES): string
    {
        $html = (string) $html;

        if (stripos($html, '<img') === false) {
            return $html;
        }

        preg_match_all('/<img\b[^>]*>/i', $html, $matches);
        $tags = array_unique($matches[0]);
        $references = collect($tags)->map(fn (string $tag): array => $this->reference($tag));
        $media = $this->media($references);

        foreach ($tags as $index => $tag) {
            ['id' => $id, 'uuid' => $uuid] = $references[$index];
            $item = $id !== null ? $media->firstWhere('id', $id) : ($uuid !== null ? $media->firstWhere('uuid', $uuid) : null);

            $html = str_replace($tag, $item instanceof Media && $item->variants->isNotEmpty()
                ? $this->picture($item, $this->attribute($tag, 'alt'), $sizes)
                : $this->lazy($tag), $html);
        }

        return $html;
    }

    /**
     * @return array{id: int|null, uuid: string|null}
     */
    private function reference(string $tag): array
    {
        $id = $this->attribute($tag, 'data-media-id');
        $src = (string) $this->attribute($tag, 'src');
        $uuid = preg_match('#/storage/media/([0-9a-f-]{36})/#i', $src, $match) === 1 ? strtolower($match[1]) : null;

        return ['id' => ctype_digit((string) $id) ? (int) $id : null, 'uuid' => $uuid];
    }

    /**
     * @param  Collection<int, array{id: int|null, uuid: string|null}>  $references
     * @return Collection<int, Media>
     */
    private function media(Collection $references): Collection
    {
        $ids = $references->pluck('id')->filter()->unique()->values();
        $uuids = $references->pluck('uuid')->filter()->unique()->values();

        if ($ids->isEmpty() && $uuids->isEmpty()) {
            return collect();
        }

        return Media::query()
            ->with('variants')
            ->where(fn ($query) => $query->whereIn('id', $ids)->orWhereIn('uuid', $uuids))
            ->get();
    }

    private function picture(Media $media, ?string $alt, string $sizes): string
    {
        return trim(Blade::render('<x-media.picture :media="$media" :alt="$alt" :sizes="$sizes" />', [
            'media' => $media,
            'alt' => $alt !== null ? html_entity_decode($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null,
            'sizes' => $sizes,
        ]));
    }

    private function lazy(string $tag): string
    {
        foreach (['loading' => 'lazy', 'decoding' => 'async'] as $name => $value) {
            if ($this->attribute($tag, $name) === null) {
                $tag = preg_replace('/^<img\b/i', '<img '.$name.'="'.$value.'"', $tag) ?? $tag;
            }
        }

        return $tag;
    }

    private function attribute(string $tag, string $name): ?string
    {
        return preg_match('/\s'.preg_quote($name, '/').'\s*=\s*(["\'])(.*?)\1/is', $tag, $match) === 1 ? $match[2] : null;
    }
}
