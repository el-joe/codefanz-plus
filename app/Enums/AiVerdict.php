<?php

namespace App\Enums;

/**
 * The AI's recommendation for a watched project.
 */
enum AiVerdict: string
{
    case Apply = 'apply';
    case Maybe = 'maybe';
    case Skip = 'skip';

    public function label(): string
    {
        return match ($this) {
            self::Apply => __('Worth applying'),
            self::Maybe => __('Maybe'),
            self::Skip => __('Not a fit'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Apply => 'success',
            self::Maybe => 'warning',
            self::Skip => 'neutral',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $verdict): array => [$verdict->value => $verdict->label()])->all();
    }
}
