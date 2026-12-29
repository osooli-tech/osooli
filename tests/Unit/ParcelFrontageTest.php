<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\ParcelBoundary;
use App\Support\ParcelFrontage;
use PHPUnit\Framework\TestCase;

/** A street's width is read from the boundary's text, never its number. */
class ParcelFrontageTest extends TestCase
{
    /** @dataProvider borders */
    public function test_the_street_width_is_read_from_the_text(string $border, ?float $width): void
    {
        $frontage = ParcelFrontage::read(new ParcelBoundary(['n_border' => $border]));

        $this->assertSame(1, $frontage['frontage_count'] ?? null, 'it is a street all the same');
        $this->assertSame($width, $frontage['widest_street']);
    }

    /** @return array<string, array{string, float|null}> */
    public static function borders(): array
    {
        return [
            'with the word' => ['شارع عرض 40 متر', 40.0],
            'without the word' => ['شارع 15 متر', 15.0],
            'joined' => ['شارع عرض20م', 20.0],
            'Arabic digits' => ['شارع عرض ٣٠ م', 30.0],
            'the street has a number only' => ['شارع رقم 538', null],
            'a number, then a width' => ['شارع رقم 538 عرض 15 متر', 15.0],
            'a width, then a parcel number' => ['شارع عرض 25 متر والقطعة رقم 12', 25.0],
            'too wide to be a street' => ['شارع 479', null],
            'no number' => ['شارع', null],
        ];
    }
}
