<?php

namespace App\Native;

use App\Services\KomaApi;
use Illuminate\Support\Carbon;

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
        return is_string($handle) && preg_match('/^'.KomaApi::HANDLE.'$/', $handle) === 1 ? '/@'.$handle.$rest : null;
    }

    /** An https image address from the API, or null so the view draws its own placeholder. */
    public static function image(mixed $url): ?string
    {
        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    /**
     * A post's pictures that can be shown (https addresses only), in order. The post card draws
     * these and a tap on one opens the same index, so the two always agree.
     *
     * @param  array<string, mixed>  $post
     * @return list<array<string, mixed>>
     */
    public static function pictures(array $post): array
    {
        return array_values(array_filter(
            is_array($post['pictures'] ?? null) ? $post['pictures'] : [],
            fn ($picture) => is_array($picture) && self::image($picture['url'] ?? null) !== null,
        ));
    }

    /** "Koma Demo" → "Koma": the greeting uses the first name. */
    public static function firstName(mixed $name): string
    {
        return is_string($name) && trim($name) !== '' ? explode(' ', trim($name))[0] : '';
    }

    /** "1 episode", "12 episodes", with the count grouped: plural("fan", 1200) is "1,200 fans". */
    public static function plural(string $word, int $count, ?string $plural = null): string
    {
        return number_format($count).' '.($count === 1 ? $word : ($plural ?? $word.'s'));
    }

    /** A short count: 999, 1.2k, 34k, 1.5M. */
    public static function count(mixed $count): string
    {
        $count = is_numeric($count) ? (int) $count : 0;

        return match (true) {
            $count >= 1_000_000 => rtrim(rtrim(number_format($count / 1_000_000, 1), '0'), '.').'M',
            $count >= 10_000 => (int) round($count / 1000).'k',
            $count >= 1000 => rtrim(rtrim(number_format($count / 1000, 1), '0'), '.').'k',
            default => (string) $count,
        };
    }

    /** "now", "5m", "3h", "2d", then the date: how long ago an ISO time was. */
    public static function ago(mixed $time): string
    {
        $at = is_string($time) ? rescue(fn () => Carbon::parse($time), report: false) : null;

        if ($at === null) {
            return '';
        }

        $seconds = max(0, now()->getTimestamp() - $at->getTimestamp());

        return match (true) {
            $seconds < 60 => 'now',
            $seconds < 3600 => intdiv($seconds, 60).'m',
            $seconds < 86400 => intdiv($seconds, 3600).'h',
            $seconds < 604800 => intdiv($seconds, 86400).'d',
            $at->year === now()->year => $at->format('j M'),
            default => $at->format('j M Y'),
        };
    }

    /**
     * Metres between two points (haversine). Runs on the phone: the fan's position never leaves it.
     *
     * @param  array{latitude: float, longitude: float}  $a
     * @param  array{latitude: float, longitude: float}  $b
     */
    public static function metres(array $a, array $b): float
    {
        $rad = M_PI / 180;
        $dLat = ($b['latitude'] - $a['latitude']) * $rad;
        $dLng = ($b['longitude'] - $a['longitude']) * $rad;
        $h = sin($dLat / 2) ** 2 + cos($a['latitude'] * $rad) * cos($b['latitude'] * $rad) * sin($dLng / 2) ** 2;

        return 6_371_000 * 2 * atan2(sqrt($h), sqrt(1 - $h));
    }

    /** "850 m", "12 km", "1,204 km". */
    public static function distance(float $metres): string
    {
        return match (true) {
            $metres < 1000 => (int) (round($metres / 10) * 10).' m',
            $metres < 10_000 => number_format($metres / 1000, 1).' km',
            default => number_format($metres / 1000).' km',
        };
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
        'visibility_off' => ['eye.slash', 'visibility_off'],
        'check' => ['checkmark', 'check'],
        'place' => ['mappin.and.ellipse', 'place'],
        'cake' => ['birthday.cake', 'cake'],
        'favorite' => ['heart.fill', 'favorite'],
        'reply' => ['arrowshape.turn.up.left', 'reply'],
        'photo' => ['photo.on.rectangle', 'photo_library'],
        'qr_scan' => ['qrcode.viewfinder', 'qr_code_scanner'],
        'edit' => ['square.and.pencil', 'edit'],
        'star' => ['star.fill', 'star'],
        'people' => ['person.2', 'group'],
        'close' => ['xmark', 'close'],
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
