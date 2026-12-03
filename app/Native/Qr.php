<?php

namespace App\Native;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * A QR code drawn with EDGE shapes. The API sends the fan card's code as an SVG, which native
 * screens can't show, so the phone encodes the same URL itself and draws each row as runs of dark
 * and light modules (a few dozen rects a row, not one per module).
 */
final class Qr
{
    /** Light modules around the code, as the QR standard asks, so scanners find its edge. */
    private const QUIET = 4;

    /**
     * Each row of the code, with its quiet zone, as runs: [dark, length in modules].
     *
     * @return list<list<array{0: bool, 1: int}>>
     */
    public static function rows(string $text): array
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M())->getMatrix();
        $size = $matrix->getWidth();
        $quiet = [[[false, $size + 2 * self::QUIET]]];
        $rows = array_fill(0, self::QUIET, $quiet[0]);

        for ($y = 0; $y < $size; $y++) {
            $runs = [[false, self::QUIET]];

            for ($x = 0; $x < $size; $x++) {
                $dark = $matrix->get($x, $y) === 1;
                $last = array_key_last($runs);

                if ($runs[$last][0] === $dark) {
                    $runs[$last][1]++;
                } else {
                    $runs[] = [$dark, 1];
                }
            }

            $last = array_key_last($runs);
            if ($runs[$last][0] === false) {
                $runs[$last][1] += self::QUIET;
            } else {
                $runs[] = [false, self::QUIET];
            }

            $rows[] = $runs;
        }

        return [...$rows, ...array_fill(0, self::QUIET, $quiet[0])];
    }

    /** How many modules wide the drawn code is, quiet zone included. */
    public static function width(array $rows): int
    {
        return array_sum(array_column($rows[0] ?? [], 1));
    }
}
