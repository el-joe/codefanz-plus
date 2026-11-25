<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Enums\MediaStatus;
use App\Models\Language;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Only optimized (ready), non-trashed library images may be attached as covers, galleries or screenshots.
 */
trait ValidatesLibraryImages
{
    protected function libraryImageRule(): Exists
    {
        return Rule::exists('media', 'id')
            ->where('status', MediaStatus::Ready->value)
            ->where(fn ($query) => $query->where('mime_type', 'like', 'image/%'))
            ->whereNull('deleted_at');
    }

    /**
     * Rules for optional language-specific images: `$field[ar]` (one id) or `$field[ar][]` (ordered ids).
     * Only active, non-default languages are accepted as keys.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function localeImageRules(string $field, bool $multiple = false, int $max = 20): array
    {
        $codes = Language::alternates()->keys()->all();
        $rules = [$field => ['nullable', $codes === [] ? 'prohibited' : 'array:'.implode(',', $codes)]];

        foreach ($codes as $code) {
            if ($multiple) {
                $rules["{$field}.{$code}"] = ['nullable', 'array', 'max:'.$max];
                $rules["{$field}.{$code}.*"] = ['integer', 'distinct', $this->libraryImageRule()];
            } else {
                $rules["{$field}.{$code}"] = ['nullable', 'integer', $this->libraryImageRule()];
            }
        }

        return $rules;
    }

    /**
     * Drop the blank rows the per-language gallery pickers always submit.
     *
     * @return array<string, list<string>>
     */
    protected function filledLocaleIds(string $key): array
    {
        return collect((array) $this->input($key, []))
            ->map(fn (mixed $ids): array => array_values(array_filter((array) $ids, fn (mixed $id): bool => filled($id))))
            ->all();
    }

    /**
     * Drop the blank selects the gallery picker always submits.
     *
     * @return list<string>
     */
    protected function filledIds(string $key): array
    {
        return array_values(array_filter((array) $this->input($key, []), fn (mixed $id): bool => filled($id)));
    }
}
