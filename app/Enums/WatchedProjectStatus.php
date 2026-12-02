<?php

namespace App\Enums;

/**
 * Where a watched Mostaql project stands in our own pipeline (nothing is ever sent to Mostaql).
 */
enum WatchedProjectStatus: string
{
    case New = 'new';
    case Seen = 'seen';
    case Shortlisted = 'shortlisted';
    case Applied = 'applied';
    case Ignored = 'ignored';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => __('New'),
            self::Seen => __('Seen'),
            self::Shortlisted => __('Shortlisted'),
            self::Applied => __('Applied on platform'),
            self::Ignored => __('Ignored'),
            self::Won => __('Won'),
            self::Lost => __('Lost'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Seen, self::Ignored => 'neutral',
            self::Shortlisted => 'brand',
            self::Applied => 'warning',
            self::Won => 'success',
            self::Lost => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])->all();
    }
}
