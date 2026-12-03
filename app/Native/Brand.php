<?php

namespace App\Native;

use RuntimeException;

/**
 * Koma's brand, read from resources/brand/tokens.json: a copy of design/tokens.json in the koma
 * repository, the one file both the website and this app take their look from. `php artisan
 * koma:brand` refreshes the copy; config/native-ui.php builds the NativePHP theme from it here.
 *
 * Plain static PHP with no container, so config files can call it.
 */
final class Brand
{
    public const FILE = __DIR__.'/../../resources/brand/tokens.json';

    /**
     * NativePHP theme token => brand token. Every colour the brand defines for both products
     * lands on one of these (tests/Feature/BrandTest.php checks that nothing is left out).
     */
    public const COLOURS = [
        'primary' => 'accent-fill',
        'on-primary' => 'on-accent',
        'secondary' => 'surface-3',
        'on-secondary' => 'text',
        'surface' => 'surface',
        'on-surface' => 'text',
        'background' => 'bg',
        'on-background' => 'text',
        'background-raised' => 'bg-raised',
        'surface-variant' => 'surface-2',
        'on-surface-variant' => 'text-2',
        'muted' => 'text-3',
        'outline' => 'line',
        'outline-strong' => 'line-strong',
        'accent' => 'accent',
        'accent-soft' => 'accent-soft',
        'destructive' => 'danger',
        'destructive-soft' => 'danger-soft',
        'success' => 'airing',
        'success-soft' => 'airing-soft',
        'warning' => 'warn',
        'warning-soft' => 'warn-soft',
        'tone' => 'tone',
        'shu' => 'shu',
    ];

    /** Content colours the brand doesn't name: white or near-black, whichever reads better. */
    public const ON = ['accent', 'destructive', 'success', 'warning'];

    /** NativePHP radius token => brand token. */
    public const RADII = [
        'radius-xs' => 'r-xs',
        'radius-sm' => 'r-sm',
        'radius-md' => 'r',
        'radius-lg' => 'r-lg',
        'radius-xl' => 'r-xl',
    ];

    /** Brand values the app reads directly rather than as a theme colour. */
    public const ELSEWHERE = [
        'series-ink-mix' => 'App\Native\SeriesTheme (the series ink)',
        'backdrop-opacity' => 'the series hero backdrop',
    ];

    /** @var array<string, mixed>|null */
    private static ?array $tokens = null;

    /** @return array<string, mixed> */
    public static function tokens(): array
    {
        if (self::$tokens === null) {
            $json = is_file(self::FILE) ? json_decode((string) file_get_contents(self::FILE), true) : null;

            if (! is_array($json) || ! is_array($json['dark'] ?? null) || ! is_array($json['light'] ?? null) || ! is_array($json['base'] ?? null)) {
                throw new RuntimeException('resources/brand/tokens.json is missing or malformed. Run php artisan koma:brand.');
            }

            self::$tokens = $json;
        }

        return self::$tokens;
    }

    /** One token's raw value for a theme ('dark' is the default; 'light' lists only changes). */
    public static function value(string $token, string $mode = 'dark'): ?string
    {
        $tokens = self::tokens();
        $value = ($mode === 'light' ? ($tokens['light'][$token] ?? null) : null) ?? $tokens['dark'][$token] ?? $tokens['base'][$token] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @return list<string> */
    public static function webOnly(): array
    {
        return array_values(array_filter(self::tokens()['webOnly'] ?? [], 'is_string'));
    }

    /** @return array<string, string> font token (font-sans…) => family name. */
    public static function nativeFonts(): array
    {
        return array_filter(self::tokens()['nativeFonts'] ?? [], 'is_string');
    }

    /**
     * The NativePHP theme: a light and a dark block, the radii, and the text sizes.
     *
     * @return array<string, mixed>
     */
    public static function theme(): array
    {
        $theme = ['light' => self::block('light'), 'dark' => self::block('dark')];

        foreach (self::RADII as $key => $token) {
            $theme[$key] = (int) self::value($token);
        }

        return $theme + ['radius-full' => 9999, 'font-sm' => 14, 'font-md' => 16, 'font-lg' => 20, 'font-xl' => 24];
    }

    /** @return array<string, string> */
    private static function block(string $mode): array
    {
        $block = [];

        foreach (self::COLOURS as $key => $token) {
            $block[$key] = self::hex((string) self::value($token, $mode));
        }

        foreach (self::ON as $key) {
            $block['on-'.$key] = self::readableOn($block[$key], $mode);
        }

        return $block;
    }

    /** `#rgb`, `#rrggbb`, `#rrggbbaa` or CSS `rgb(r g b / a)` as lower-case `#rrggbb[aa]`. */
    public static function hex(string $colour): string
    {
        $colour = strtolower(trim($colour));

        if (preg_match('/^#([0-9a-f]{3})$/', $colour, $m)) {
            return '#'.implode('', array_map(fn ($c) => $c.$c, str_split($m[1])));
        }

        if (preg_match('/^#[0-9a-f]{6}([0-9a-f]{2})?$/', $colour)) {
            return $colour;
        }

        if (preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)\s*(?:[\/,]\s*([\d.]+)(%?))?\s*\)$/', $colour, $m)) {
            $alpha = isset($m[4]) && $m[4] !== '' ? ((float) $m[4]) / (($m[5] ?? '') === '%' ? 100 : 1) : 1.0;
            $hex = sprintf('#%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));

            return $alpha >= 1 ? $hex : $hex.sprintf('%02x', (int) round(max(0, $alpha) * 255));
        }

        throw new RuntimeException("Brand colour [{$colour}] isn't a hex or rgb() value.");
    }

    /** White, or the darkest background, whichever has more contrast on $colour. */
    public static function readableOn(string $colour, string $mode = 'dark'): string
    {
        $ink = self::hex((string) self::value('bg', 'dark'));

        return self::contrast($colour, '#ffffff') >= self::contrast($colour, $ink) ? '#ffffff' : $ink;
    }

    /** WCAG contrast ratio of two opaque colours. */
    public static function contrast(string $a, string $b): float
    {
        [$la, $lb] = [self::luminance($a), self::luminance($b)];

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $channel = function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = sscanf(substr(self::hex($hex), 0, 7), '#%02x%02x%02x');

        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }
}
