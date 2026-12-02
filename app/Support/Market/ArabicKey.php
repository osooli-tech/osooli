<?php

declare(strict_types=1);

namespace App\Support\Market;

/**
 * One spelling for a place name, so the ministry's "الدرعيه/ حى العمارية"
 * and our "العمارية" meet: alef forms, taa marbuta and alef maqsura folded,
 * "حي/مخطط/مركز", the article "ال" and trailing plan numbers ("بطين-1") dropped.
 */
final class ArabicKey
{
    private const PREFIXES = '/^(حي|حى|مخطط|مركز)\s+/u';

    public static function of(?string $name): string
    {
        $s = trim((string) $name);
        $s = (string) preg_replace('/\(.*?\)/u', '', $s);
        $s = (string) preg_replace('/[أإآ]/u', 'ا', $s);
        $s = str_replace(['ة', 'ى'], ['ه', 'ي'], $s);
        $s = trim((string) preg_replace('/\s+/u', ' ', $s));
        $s = (string) preg_replace(self::PREFIXES, '', $s);
        $s = (string) preg_replace('/[-_]?\s*\d+$/u', '', $s);
        $s = (string) preg_replace('/(^|\s)ال(?=\S{2,})/u', '$1', $s);

        return trim($s);
    }
}
