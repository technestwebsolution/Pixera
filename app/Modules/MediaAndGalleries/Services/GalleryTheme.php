<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use Illuminate\Validation\Rule;

final class GalleryTheme
{
    public const FONTS = ['inter', 'georgia', 'playfair', 'merriweather', 'mono'];

    public const COLOR_MODES = ['light', 'dark'];

    public const PHOTO_SIZES = ['large', 'medium', 'small'];

    public const PADDINGS = ['large', 'small'];

    public const TEMPLATES = ['original', 'bordered', 'left_aligned', 'label', 'central_card'];

    /** @return array{font: string, color_mode: string, photo_size: string, padding: string, template: string} */
    public static function defaults(): array
    {
        return [
            'font' => 'inter',
            'color_mode' => 'light',
            'photo_size' => 'medium',
            'padding' => 'small',
            'template' => 'original',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $theme
     * @return array{font: string, color_mode: string, photo_size: string, padding: string, template: string}
     */
    public static function normalize(?array $theme): array
    {
        $defaults = self::defaults();
        if (! is_array($theme)) {
            return $defaults;
        }

        return [
            'font' => in_array($theme['font'] ?? null, self::FONTS, true) ? (string) $theme['font'] : $defaults['font'],
            'color_mode' => in_array($theme['color_mode'] ?? null, self::COLOR_MODES, true) ? (string) $theme['color_mode'] : $defaults['color_mode'],
            'photo_size' => in_array($theme['photo_size'] ?? null, self::PHOTO_SIZES, true) ? (string) $theme['photo_size'] : $defaults['photo_size'],
            'padding' => in_array($theme['padding'] ?? null, self::PADDINGS, true) ? (string) $theme['padding'] : $defaults['padding'],
            'template' => in_array($theme['template'] ?? null, self::TEMPLATES, true) ? (string) $theme['template'] : $defaults['template'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function rules(string $prefix = 'theme'): array
    {
        return [
            $prefix => ['sometimes', 'array'],
            $prefix.'.font' => ['sometimes', 'string', Rule::in(self::FONTS)],
            $prefix.'.color_mode' => ['sometimes', 'string', Rule::in(self::COLOR_MODES)],
            $prefix.'.photo_size' => ['sometimes', 'string', Rule::in(self::PHOTO_SIZES)],
            $prefix.'.padding' => ['sometimes', 'string', Rule::in(self::PADDINGS)],
            $prefix.'.template' => ['sometimes', 'string', Rule::in(self::TEMPLATES)],
        ];
    }
}
