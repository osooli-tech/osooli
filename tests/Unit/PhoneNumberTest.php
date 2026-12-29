<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\TestCase;

/** A number without a country code is Saudi; any other has to carry its code. */
class PhoneNumberTest extends TestCase
{
    /** @dataProvider mobiles */
    public function test_an_accepted_number_is_read_the_same_however_it_is_written(string $written, string $normalised, string $international): void
    {
        $this->assertTrue(PhoneNumber::isValid($written));
        $this->assertSame($normalised, PhoneNumber::normalise($written));
        $this->assertSame($international, PhoneNumber::international($written));
    }

    /** @return array<string, array{string, string, string}> */
    public static function mobiles(): array
    {
        return [
            'local' => ['0551234567', '551234567', '+966551234567'],
            'without the zero' => ['551234567', '551234567', '+966551234567'],
            'bare country code' => ['966551234567', '551234567', '+966551234567'],
            'plus' => ['+966 55 123 4567', '551234567', '+966551234567'],
            'double zero' => ['00966551234567', '551234567', '+966551234567'],
            'code and zero' => ['+9660551234567', '551234567', '+966551234567'],
            'Arabic digits' => ['٠٥٥١٢٣٤٥٦٧', '551234567', '+966551234567'],
            'Persian digits' => ['۰۵۵۱۲۳۴۵۶۷', '551234567', '+966551234567'],
            'dashes' => ['055-123-4567', '551234567', '+966551234567'],
            'pasted with direction marks' => ["\u{202A}+966 55 123 4567\u{202C}", '551234567', '+966551234567'],
            'Jordan, plus' => ['+962 7 9123 4567', '962791234567', '+962791234567'],
            'Jordan, double zero' => ['00962791234567', '962791234567', '+962791234567'],
            'Jordan, Arabic digits' => ['+٩٦٢٧٩١٢٣٤٥٦٧', '962791234567', '+962791234567'],
            'Emirates' => ['+971501234567', '971501234567', '+971501234567'],
            'United States' => ['+1 (415) 555-2671', '14155552671', '+14155552671'],
        ];
    }

    /** @dataProvider refused */
    public function test_anything_else_is_refused(string $written): void
    {
        $this->assertFalse(PhoneNumber::isValid($written));
        $this->assertNull(PhoneNumber::international($written));
    }

    /** @return array<string, array{string}> */
    public static function refused(): array
    {
        return [
            'empty' => [''],
            'a digit short' => ['055123456'],
            'a digit over' => ['05512345678'],
            'Saudi landline' => ['0112345678'],
            'Saudi landline with the code' => ['+966112345678'],
            'another country without its mark' => ['962791234567'],
            'another country, local form' => ['01001234567'],
            'letters' => ['05abcdefgh'],
            'letters after a number' => ['0551234567 ext'],
            'plus in the middle' => ['055+1234567'],
            'two numbers' => ['0551234567 / 0559876543'],
            'too long' => ['+9627912345678901'],
            // Would be compared as 0508123456, somebody else's Saudi mobile.
            'another country reading as Saudi' => ['+508123456'],
        ];
    }

    public function test_an_office_may_give_a_saudi_landline(): void
    {
        foreach (['0112345678', '+966112345678', '920012345', '8001234567', '0551234567', '+97141234567'] as $phone) {
            $this->assertTrue(PhoneNumber::isValidForOffice($phone), $phone);
        }

        foreach (['055123456', '01001234567', '1234567', 'office'] as $phone) {
            $this->assertFalse(PhoneNumber::isValidForOffice($phone), $phone);
        }
    }
}
