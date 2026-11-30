<?php

namespace App\Domain\StampCards\Support;

/**
 * A stamp card's look, stored as JSON on the programme. normalize() is the single gate: whatever the designer
 * (or a crafted request) sends, only known keys and safe values come out — colours are #rrggbb, images are
 * paths on the public disk under stamp-cards/.
 */
class CardDesign
{
    public const LAYOUTS = ['two_rows', 'rows_5', 'rows_4', 'rows_3', 'one_row'];

    public const FRAMES = ['none', 'circle', 'oval', 'square'];

    public const EMPTY_STYLES = ['outline', 'faded', 'tinted', 'solid', 'icon'];

    public const FONTS = ['sans', 'serif'];

    /** Ready-made looks the owner can start from (inspired by real salon cards). */
    public const PRESETS = [
        'muse' => ['background' => '#DCD3E6', 'text' => '#1C1A17', 'accent' => '#1C1A17', 'stamp' => '#1C1A17', 'empty' => '#1C1A17', 'icon' => 'lady', 'frame' => 'oval', 'empty_style' => 'outline', 'layout' => 'rows_5', 'font' => 'serif'],
        'blossom' => ['background' => '#E8E8E8', 'text' => '#E06BA8', 'accent' => '#E06BA8', 'stamp' => '#E0559A', 'empty' => '#3A3A3A', 'icon' => 'flower', 'frame' => 'none', 'empty_style' => 'tinted', 'layout' => 'rows_4', 'font' => 'serif'],
        'glossy' => ['background' => '#E6D5C3', 'text' => '#1C1A17', 'accent' => '#B0131F', 'stamp' => '#B0131F', 'empty' => '#B0131F', 'icon' => 'polish', 'frame' => 'none', 'empty_style' => 'faded', 'layout' => 'one_row', 'font' => 'serif'],
        'atelier' => ['background' => '#FFFFFF', 'text' => '#1C1A17', 'accent' => '#1C1A17', 'stamp' => '#1C1A17', 'empty' => '#1C1A17', 'icon' => 'dryer', 'frame' => 'none', 'empty_style' => 'faded', 'layout' => 'two_rows', 'font' => 'sans'],
        'noir' => ['background' => '#1C1A17', 'text' => '#F5EFE6', 'accent' => '#C8A96A', 'stamp' => '#C8A96A', 'empty' => '#F5EFE6', 'icon' => 'diamond', 'frame' => 'circle', 'empty_style' => 'outline', 'layout' => 'rows_5', 'font' => 'serif'],
        'champagne' => ['background' => '#F4ECDF', 'text' => '#3B2F26', 'accent' => '#A88B4F', 'stamp' => '#A88B4F', 'empty' => '#A88B4F', 'icon' => 'lashes', 'frame' => 'circle', 'empty_style' => 'faded', 'layout' => 'rows_5', 'font' => 'serif'],
    ];

    public static function defaults(): array
    {
        return [
            'layout' => 'rows_5',
            'icon' => 'lady',               // preset key, used when no filled image is uploaded
            'image' => null,                // uploaded filled stamp (public disk path)
            'empty_icon' => null,           // preset key for empty stamps (empty_style = icon)
            'empty_image' => null,          // uploaded empty stamp (empty_style = icon)
            'frame' => 'oval',
            'empty_style' => 'outline',
            'background' => '#DCD3E6',
            'text' => '#1C1A17',
            'accent' => '#1C1A17',
            'stamp' => '#1C1A17',
            'empty' => '#1C1A17',
            'font' => 'serif',
            'logo' => null,                 // uploaded card logo; falls back to the salon logo, then the salon name
            'wordmark' => null,             // text shown when there is no logo
            'label_stamps' => ['en' => 'STAMP', 'ar' => 'الأختام'],
            'label_name' => ['en' => 'FULL NAME', 'ar' => 'الاسم الكامل'],
            'show_reward' => true,
            'show_code' => true,
        ];
    }

    public static function normalize(array $in): array
    {
        $d = self::defaults();
        $hex = fn ($v, $fallback) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : $fallback;
        $pick = fn ($v, array $allowed, $fallback) => in_array($v, $allowed, true) ? $v : $fallback;
        $path = fn ($v) => is_string($v) && preg_match('#^stamp-cards/[A-Za-z0-9/_\-]+\.(png|jpe?g|webp)$#', $v) ? $v : null;
        $text = fn ($v, $fallback) => [
            'en' => mb_substr(trim(strip_tags((string) (data_get($v, 'en') ?? $fallback['en']))), 0, 24) ?: $fallback['en'],
            'ar' => mb_substr(trim(strip_tags((string) (data_get($v, 'ar') ?? $fallback['ar']))), 0, 24) ?: $fallback['ar'],
        ];

        return [
            'layout' => $pick($in['layout'] ?? null, self::LAYOUTS, $d['layout']),
            'icon' => is_string($in['icon'] ?? null) && StampIcons::has($in['icon']) ? $in['icon'] : $d['icon'],
            'image' => $path($in['image'] ?? null),
            'empty_icon' => is_string($in['empty_icon'] ?? null) && StampIcons::has($in['empty_icon']) ? $in['empty_icon'] : null,
            'empty_image' => $path($in['empty_image'] ?? null),
            'frame' => $pick($in['frame'] ?? null, self::FRAMES, $d['frame']),
            'empty_style' => $pick($in['empty_style'] ?? null, self::EMPTY_STYLES, $d['empty_style']),
            'background' => $hex($in['background'] ?? null, $d['background']),
            'text' => $hex($in['text'] ?? null, $d['text']),
            'accent' => $hex($in['accent'] ?? null, $d['accent']),
            'stamp' => $hex($in['stamp'] ?? null, $d['stamp']),
            'empty' => $hex($in['empty'] ?? null, $d['empty']),
            'font' => $pick($in['font'] ?? null, self::FONTS, $d['font']),
            'logo' => $path($in['logo'] ?? null),
            'wordmark' => filled($in['wordmark'] ?? null) ? mb_substr(trim(strip_tags((string) $in['wordmark'])), 0, 28) : null,
            'label_stamps' => $text($in['label_stamps'] ?? null, $d['label_stamps']),
            'label_name' => $text($in['label_name'] ?? null, $d['label_name']),
            'show_reward' => (bool) ($in['show_reward'] ?? $d['show_reward']),
            'show_code' => (bool) ($in['show_code'] ?? $d['show_code']),
        ];
    }

    /** Stamps per row for a layout and a stamp count. */
    public static function perRow(string $layout, int $count): int
    {
        return max(1, match ($layout) {
            'one_row' => $count,
            'rows_5' => min(5, $count),
            'rows_4' => min(4, $count),
            'rows_3' => min(3, $count),
            default => (int) ceil($count / 2),
        });
    }

    /** @return list<list<int>> stamp numbers (1-based) per row; the last row is centred when shorter. */
    public static function rows(string $layout, int $count): array
    {
        return array_map('array_values', array_chunk(range(1, max(1, $count)), self::perRow($layout, $count)));
    }

    /** Relative luminance check: dark backgrounds need light QR frames, etc. */
    public static function isDark(string $hex): bool
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) < 140;
    }
}
