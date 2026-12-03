<?php

namespace Tests\Feature;

use App\Native\Brand;
use App\Native\SeriesTheme;
use Tests\TestCase;

/**
 * The app's theme comes from resources/brand/tokens.json, a copy of koma's design/tokens.json.
 * These tests fail when a brand token the app should use has nowhere to go, so the app can't
 * quietly drift from the website.
 */
class BrandTest extends TestCase
{
    public function test_every_app_colour_in_the_brand_has_a_theme_value_in_light_and_dark(): void
    {
        $tokens = Brand::tokens();
        $names = array_unique([...array_keys($tokens['dark']), ...array_keys($tokens['light'])]);
        $mapped = array_flip(Brand::COLOURS);

        foreach (array_diff($names, Brand::webOnly()) as $name) {
            if (array_key_exists($name, Brand::ELSEWHERE)) {
                $this->assertNotNull(Brand::value($name, 'light'), "{$name} has no light value");

                continue;
            }

            $this->assertArrayHasKey($name, $mapped, "Brand colour [{$name}] isn't mapped to a theme token in App\\Native\\Brand::COLOURS.");

            foreach (['light', 'dark'] as $mode) {
                $value = config("native-ui.theme.{$mode}.{$mapped[$name]}");
                $this->assertSame($this->asStored(Brand::hex((string) Brand::value($name, $mode))), strtolower((string) $value), "{$mode} {$mapped[$name]} doesn't match the brand's {$name}");
            }
        }
    }

    public function test_every_colour_has_a_readable_content_colour(): void
    {
        foreach (['light', 'dark'] as $mode) {
            $theme = config("native-ui.theme.{$mode}");

            foreach (['primary', 'secondary', 'surface', 'background', 'accent', 'destructive', 'success', 'warning'] as $token) {
                $this->assertArrayHasKey("on-{$token}", $theme, "{$mode} has no on-{$token}");
            }

            foreach (['primary', 'surface', 'background'] as $token) {
                $this->assertGreaterThanOrEqual(4.5, Brand::contrast(strtolower($theme[$token]), strtolower($theme["on-{$token}"])), "{$mode} on-{$token} is below 4.5:1");
            }
        }
    }

    public function test_the_radii_and_fonts_are_wired(): void
    {
        foreach (Brand::RADII as $key => $token) {
            $this->assertSame((int) Brand::value($token), config("native-ui.theme.{$key}"));
        }

        $fonts = config('native-ui.fonts');
        $this->assertSame($fonts['sans'], $fonts['default']);

        foreach (Brand::nativeFonts() as $token => $family) {
            $alias = substr($token, strlen('font-'));
            $this->assertArrayHasKey($alias, $fonts, "No font alias [{$alias}] for the brand's {$token}");
            $this->assertStringStartsWith(str_replace(' ', '', $family).'-', $fonts[$alias]);
            $this->assertFileExists(resource_path("fonts/{$fonts[$alias]}.ttf"));
        }

        foreach (['sans-semibold', 'sans-bold'] as $alias) {
            $this->assertFileExists(resource_path("fonts/{$fonts[$alias]}.ttf"));
        }
    }

    public function test_series_shades_are_mixed_like_the_website(): void
    {
        $this->assertSame('#000000', SeriesTheme::mixWithBlack('#3d7bd9', 0));
        $this->assertSame('#3d7bd9', SeriesTheme::mixWithBlack('#3d7bd9', 1));

        $dark = SeriesTheme::tokens('#3d7bd9', 'dark');
        $this->assertSame('#3d7bd9', $dark['series-ink'], 'Dark ink is the series colour itself (series-ink-mix 100%)');
        $this->assertSame('#3d7bd924', $dark['series-soft']);
        $this->assertSame('#3d7bd961', $dark['series-line']);
        $this->assertSame($dark['series-fill'], $dark['primary']);
        $this->assertGreaterThanOrEqual(4.5, Brand::contrast($dark['primary'], $dark['on-primary']));
    }

    /** The UI plugin keeps alpha colours as #AARRGGBB, the order iOS and Android read. */
    private function asStored(string $hex): string
    {
        return strlen($hex) === 9 ? '#'.substr($hex, 7, 2).substr($hex, 1, 6) : $hex;
    }

    public function test_rgb_colours_become_hex_with_alpha(): void
    {
        $this->assertSame('#ffffff13', Brand::hex('rgb(255 255 255 / 0.075)'));
        $this->assertSame('#0a0b0e', Brand::hex('#0A0B0E'));
        $this->assertSame('#ff6b95', Brand::hex('rgb(255 107 149)'));
    }
}
