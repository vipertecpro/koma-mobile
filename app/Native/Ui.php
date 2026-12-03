<?php

namespace App\Native;

/**
 * Small formatting helpers the screens' Blade views share. Everything the API sends is data:
 * these turn it into labels, and refuse values that aren't what they claim to be (a colour that
 * isn't a hex colour, a link that isn't a path inside the app).
 */
final class Ui
{
    /** A series' own colour, or null when the API sent something that isn't a #rrggbb colour. */
    public static function colour(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtolower($value) : null;
    }

    /** "TV", "Movie", "OVA" … as the web app writes them. */
    public static function format(mixed $format): ?string
    {
        if (! is_string($format) || $format === '') {
            return null;
        }

        return $format === 'movie' ? 'Movie' : strtoupper(str_replace('_', ' ', $format));
    }

    /** Chinese and Korean animation have names of their own on Koma; Japanese is the default. */
    public static function origin(mixed $country): ?string
    {
        return match ($country) {
            'CN' => 'Donghua',
            'KR' => 'Aeni',
            default => null,
        };
    }

    /**
     * The line under a series' title: year, format, origin.
     *
     * @param  array<string, mixed>  $series
     */
    public static function facts(array $series): string
    {
        return implode(' · ', array_filter([
            is_int($series['year'] ?? null) ? (string) $series['year'] : null,
            self::format($series['format'] ?? null),
            self::origin($series['country'] ?? null),
        ]));
    }

    /** A score with one decimal, or null when the series has none yet. */
    public static function score(mixed $score): ?string
    {
        return is_int($score) || is_float($score) ? number_format((float) $score, 1) : null;
    }

    /** The path of a screen in the app for a slug, or null when the slug isn't one. */
    public static function path(string $prefix, mixed $slug): ?string
    {
        return is_string($slug) && preg_match('/^[A-Za-z0-9-]+$/', $slug) === 1 ? $prefix.$slug : null;
    }

    /** The path of a fan's profile (plus $rest, such as "/followers"), or null when the handle isn't one. */
    public static function profile(mixed $handle, string $rest = ''): ?string
    {
        return is_string($handle) && preg_match('/^[A-Za-z0-9_.]+$/', $handle) === 1 ? '/@'.$handle.$rest : null;
    }

    /** An https image address from the API, or null so the view draws its own placeholder. */
    public static function image(mixed $url): ?string
    {
        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    /** "Koma Demo" → "Koma": the greeting uses the first name. */
    public static function firstName(mixed $name): string
    {
        return is_string($name) && trim($name) !== '' ? explode(' ', trim($name))[0] : '';
    }

    /**
     * Icons EDGE doesn't map by name on both platforms, as [SF Symbol, Material Icon]. Names EDGE
     * maps itself (search, filter, close, mail, lock, qr, fingerprint…) need no entry.
     */
    private const ICONS = [
        'bookmark' => ['bookmark', 'bookmark'],
        'chat_bubble_outline' => ['bubble.left', 'chat_bubble_outline'],
        'chevron_right' => ['chevron.right', 'chevron_right'],
        'delete' => ['trash', 'delete'],
        'explore' => ['safari', 'explore'],
        'fingerprint' => ['faceid', 'fingerprint'],
        'lock' => ['lock.fill', 'lock'],
        'search_off' => ['magnifyingglass', 'search_off'],
        'shield' => ['shield.lefthalf.filled', 'shield'],
        'verified' => ['checkmark.seal.fill', 'verified'],
        'visibility' => ['eye', 'visibility'],
        'wifi_off' => ['wifi.slash', 'wifi_off'],
    ];

    /** The SF Symbol for one of Koma's icon names, for `<icon :ios>`. */
    public static function sf(string $name): string
    {
        return self::ICONS[$name][0] ?? $name;
    }

    /** The Material Icon for one of Koma's icon names, for `<icon :android>`. */
    public static function material(string $name): string
    {
        return self::ICONS[$name][1] ?? $name;
    }
}
