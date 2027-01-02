<?php

declare(strict_types=1);

namespace App\Support;

/** A parcel's number as read on a card: one made of several parcels is named by its first and a count. */
final class ParcelNumber
{
    /** Up to this many numbers are short enough to read whole. */
    private const SHOWN_WHOLE = 2;

    public static function short(?string $number): ?string
    {
        $parts = preg_split('/\s*[+,،]\s*/u', trim((string) $number), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $others = count($parts) - 1;

        return $others < self::SHOWN_WHOLE
            ? $number
            : trans_choice('parcels.merged_no', $others, ['first' => $parts[0], 'count' => $others]);
    }
}
