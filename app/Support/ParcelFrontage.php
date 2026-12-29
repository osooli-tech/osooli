<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ParcelBoundary;

/**
 * Reads a parcel's frontage from its surveyed boundary text — which sides
 * face a street and how wide each street is. Corner lots and facing direction
 * drive price in the Saudi market, and the boundary record already states
 * them in words ("شارع عرض 20 متر"); this only parses what is written.
 */
final class ParcelFrontage
{
    public const SIDES = ['n', 'e', 's', 'w'];

    /** No street here is wider; a larger number in the text is something else. */
    private const MAX_STREET_WIDTH = 100.0;

    /** Tolerance for calling opposite sides equal (a rectangular lot). */
    private const REGULAR_TOLERANCE = 0.02;

    /**
     * @return array{
     *     streets: array<string, float|null>,
     *     dims: array<string, float|null>,
     *     frontage_count: int,
     *     frontage_length: float,
     *     widest_street: float|null,
     *     is_corner: bool,
     *     is_regular: bool|null,
     *     perimeter: float|null
     * }|null
     */
    public static function read(?ParcelBoundary $boundary): ?array
    {
        if ($boundary === null) {
            return null;
        }

        $streets = [];
        $dims = [];
        foreach (self::SIDES as $side) {
            $text = (string) $boundary->{$side.'_border'};
            $dims[$side] = is_numeric($boundary->{$side.'_dim'}) ? (float) $boundary->{$side.'_dim'} : null;

            if (str_contains($text, 'شارع') || str_contains($text, 'ممر')) {
                // A street without a written width still counts.
                $streets[$side] = self::widthIn($text);
            }
        }

        $known = array_filter($dims, static fn (?float $d) => $d !== null);
        $frontageLength = array_sum(array_map(static fn (string $side) => $dims[$side] ?? 0.0, array_keys($streets)));
        $widths = array_filter($streets, static fn (?float $w) => $w !== null);

        return [
            'streets' => $streets,
            'dims' => $dims,
            'frontage_count' => count($streets),
            'frontage_length' => round($frontageLength, 2),
            'widest_street' => $widths === [] ? null : max($widths),
            'is_corner' => count($streets) >= 2,
            'is_regular' => count($known) === 4
                ? self::close($dims['n'], $dims['s']) && self::close($dims['e'], $dims['w'])
                : null,
            'perimeter' => count($known) === 4 ? round(array_sum($known), 2) : null,
        ];
    }

    /**
     * The facing in words, e.g. "شمالية غربية" for a north-west corner lot.
     *
     * @param  array{streets: array<string, float|null>}  $frontage
     */
    public static function facingLabel(array $frontage): ?string
    {
        $sides = array_values(array_intersect(self::SIDES, array_keys($frontage['streets'])));

        return $sides === [] ? null : implode(' ', array_map(static fn (string $s) => __('portal.side.'.$s), $sides));
    }

    /**
     * What the lot is by the streets it faces: a corner, or three sides and
     * more; null for the rest.
     *
     * @param  array{frontage_count: int}  $frontage
     */
    public static function lotLabel(array $frontage): ?string
    {
        return match (true) {
            $frontage['frontage_count'] >= 3 => __('portal.lot_three_plus'),
            $frontage['frontage_count'] === 2 => __('portal.lot_corner'),
            default => null,
        };
    }

    /**
     * The width written in a boundary's text: the number after "عرض", else the
     * first number — never the street's own number ("شارع رقم 538").
     */
    private static function widthIn(string $text): ?float
    {
        $text = (string) preg_replace('/رقم\s*[\d\/]+/u', '', self::latinDigits($text));

        if (! preg_match('/عرض\D{0,5}(\d+(?:\.\d+)?)/u', $text, $m) && ! preg_match('/(\d+(?:\.\d+)?)/u', $text, $m)) {
            return null;
        }

        $width = (float) $m[1];

        return $width > 0 && $width <= self::MAX_STREET_WIDTH ? $width : null;
    }

    private static function close(?float $a, ?float $b): bool
    {
        return $a !== null && $b !== null && abs($a - $b) <= max($a, $b) * self::REGULAR_TOLERANCE;
    }

    private static function latinDigits(string $text): string
    {
        return strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }
}
