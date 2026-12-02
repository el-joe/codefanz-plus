<?php

namespace App\Enums;

/**
 * Background colour of a personal admin note.
 */
enum NoteColor: string
{
    case Default = 'default';
    case Yellow = 'yellow';
    case Orange = 'orange';
    case Red = 'red';
    case Pink = 'pink';
    case Purple = 'purple';
    case Blue = 'blue';
    case Teal = 'teal';
    case Green = 'green';

    public function label(): string
    {
        return match ($this) {
            self::Default => __('Default'),
            self::Yellow => __('Yellow'),
            self::Orange => __('Orange'),
            self::Red => __('Red'),
            self::Pink => __('Pink'),
            self::Purple => __('Purple'),
            self::Blue => __('Blue'),
            self::Teal => __('Teal'),
            self::Green => __('Green'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $color): array => [$color->value => $color->label()])->all();
    }
}
