<?php

declare(strict_types=1);

namespace App\Support;

/**
 * One reading of a phone for the whole platform. A number without a country
 * code is Saudi; any other country's has to start with its code, as + or 00.
 */
final class PhoneNumber
{
    private const SAUDI_CODE = '966';

    private const SAUDI_MOBILE = '/^5\d{8}$/';

    /** Area lines (011…), 9200 and 800 numbers. */
    private const SAUDI_LINE = '/^(?:1[1-7]\d{7}|9200\d{5}|800\d{7})$/';

    /** Country code and number together, as E.164 limits them. */
    private const INTERNATIONAL = '/^[1-9]\d{7,14}$/';

    /**
     * Any accepted way of writing a number, reduced to one form to compare by:
     * a Saudi number without its code (5XXXXXXXX), any other with it.
     */
    public static function normalise(string $phone): string
    {
        $digits = preg_replace('/\D/', '', self::latinDigits($phone)) ?? '';

        foreach (['00'.self::SAUDI_CODE, self::SAUDI_CODE] as $prefix) {
            if (str_starts_with($digits, $prefix)) {
                $digits = substr($digits, strlen($prefix));
                break;
            }
        }

        return ltrim($digits, '0');
    }

    /** A Saudi mobile, or a number of another country written with its code. */
    public static function isValid(string $phone): bool
    {
        return self::international($phone) !== null;
    }

    /** As isValid(), and a Saudi landline too: an office may have no mobile. */
    public static function isValidForOffice(string $phone): bool
    {
        return self::isValid($phone)
            || (self::isWellFormed($phone) && ! self::namesOtherCountry($phone) && preg_match(self::SAUDI_LINE, self::normalise($phone)) === 1);
    }

    /** The number as + and its country code, for sending to; null when it is not one. */
    public static function international(string $phone): ?string
    {
        if (! self::isWellFormed($phone)) {
            return null;
        }

        $normalised = self::normalise($phone);
        $saudi = preg_match(self::SAUDI_MOBILE, $normalised) === 1;

        if (! self::namesOtherCountry($phone)) {
            return $saudi ? '+'.self::SAUDI_CODE.$normalised : null;
        }

        // Another country's number that reads as a Saudi one would open that person's account.
        $written = self::afterCodeMark($phone);

        return ! $saudi && preg_match(self::INTERNATIONAL, $written) === 1 ? '+'.$written : null;
    }

    /** As people write it here: 05… for a Saudi mobile, + and the code for another country's; anything else as stored. */
    public static function display(?string $phone): ?string
    {
        $international = self::international((string) $phone);

        return match (true) {
            $international === null => $phone,
            str_starts_with($international, '+'.self::SAUDI_CODE) => '0'.self::normalise($international),
            default => $international,
        };
    }

    private static function namesOtherCountry(string $phone): bool
    {
        $written = self::afterCodeMark($phone);

        return $written !== '' && ! str_starts_with($written, self::SAUDI_CODE);
    }

    /** The digits after + or 00; empty when the number has neither. */
    private static function afterCodeMark(string $phone): string
    {
        $compact = preg_replace('/[^\d+]/', '', self::latinDigits($phone)) ?? '';

        return preg_match('/^(?:\+|00)(\d+)$/', $compact, $m) === 1 ? $m[1] : '';
    }

    /** Digits with the marks people put between them, and + only in front. */
    private static function isWellFormed(string $phone): bool
    {
        return preg_match('/^\+?[\d\s()\-]+$/', trim(self::latinDigits($phone))) === 1;
    }

    private static function latinDigits(string $text): string
    {
        // Phones pasted from WhatsApp or Contacts carry invisible direction marks.
        $text = preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text) ?? $text;

        return strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }
}
