<?php

namespace App\Native;

use Native\Mobile\UI\Theme;

/**
 * A series' own colour on its screens (series, episode, character), as the website does: the API
 * sends theme_colour and the shades are mixed from it the same way, in Oklab.
 *
 * - fill: series 56% with black, behind white or black text (buttons, the selected chip)
 * - ink: series mixed with black by the brand's series-ink-mix (100% dark, 62% light): text
 * - soft: the series colour at 14% opacity; line: at 38%
 *
 * wear() merges them over the brand theme; reset() goes back to sakura. Screens that wear a
 * colour implement WearsSeriesColour; AppServiceProvider resets the theme whenever any other
 * screen is mounted or resumed, so the colour never leaks onto Home or a post.
 */
final class SeriesTheme
{
    private static ?string $worn = null;

    public static function wear(?string $colour): void
    {
        $colour = Ui::colour($colour);

        if ($colour === null) {
            self::reset();

            return;
        }

        if ($colour === self::$worn) {
            return;
        }

        Theme::merge(['light' => self::tokens($colour, 'light'), 'dark' => self::tokens($colour, 'dark')]);
        self::$worn = $colour;
    }

    /**
     * Back to sakura. This merges the brand's own values back rather than calling Theme::reset():
     * on a device, reset() didn't reach a screen already drawn and dropped the bundled fonts.
     */
    public static function reset(): void
    {
        if (self::$worn !== null) {
            Theme::merge(['light' => self::brand('light'), 'dark' => self::brand('dark')]);
            self::$worn = null;
        }
    }

    /** @return array<string, string> The brand's values for the tokens a series overrides. */
    private static function brand(string $mode): array
    {
        return array_intersect_key(Brand::theme()[$mode], array_flip(['primary', 'on-primary', 'accent']));
    }

    public static function worn(): ?string
    {
        return self::$worn;
    }

    /** @return array<string, string> */
    public static function tokens(string $colour, string $mode): array
    {
        $fill = self::mixWithBlack($colour, 0.56);
        $inkMix = ((float) rtrim((string) Brand::value('series-ink-mix', $mode), '%')) / 100;
        $ink = self::mixWithBlack($colour, $inkMix > 0 ? $inkMix : 1.0);

        return [
            'primary' => $fill,
            'on-primary' => Brand::readableOn($fill),
            'accent' => $ink,
            'series' => $colour,
            'series-fill' => $fill,
            'series-ink' => $ink,
            'series-soft' => $colour.'24',
            'series-line' => $colour.'61',
        ];
    }

    /** CSS color-mix(in oklab, $colour $share, black): black is the Oklab origin, so it scales. */
    public static function mixWithBlack(string $colour, float $share): string
    {
        [$r, $g, $b] = sscanf(substr(Brand::hex($colour), 0, 7), '#%02x%02x%02x');
        $lin = fn (int $c) => ($c /= 255) <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        [$r, $g, $b] = [$lin($r), $lin($g), $lin($b)];

        $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
        $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
        $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;
        [$l, $m, $s] = [$l ** (1 / 3), $m ** (1 / 3), $s ** (1 / 3)];

        $L = (0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s) * $share;
        $A = (1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s) * $share;
        $B = (0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s) * $share;

        $l = ($L + 0.3963377774 * $A + 0.2158037573 * $B) ** 3;
        $m = ($L - 0.1055613458 * $A - 0.0638541728 * $B) ** 3;
        $s = ($L - 0.0894841775 * $A - 1.2914855480 * $B) ** 3;

        $out = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
        $srgb = fn (float $c) => (int) round(255 * max(0, min(1, $c <= 0.0031308 ? 12.92 * $c : 1.055 * $c ** (1 / 2.4) - 0.055)));

        return sprintf('#%02x%02x%02x', ...array_map($srgb, $out));
    }
}
