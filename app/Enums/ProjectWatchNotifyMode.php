<?php

namespace App\Enums;

/**
 * Which new Mostaql projects are emailed.
 */
enum ProjectWatchNotifyMode: string
{
    case All = 'all';
    case Keywords = 'keywords';
    case Ai = 'ai';

    public function label(): string
    {
        return match ($this) {
            self::All => __('Every new project'),
            self::Keywords => __('Only projects matching my keywords'),
            self::Ai => __('Only projects the AI rates “apply” or “maybe”'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $mode): array => [$mode->value => $mode->label()])->all();
    }
}
