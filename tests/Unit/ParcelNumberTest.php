<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ParcelNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A merged parcel is named by its first number and how many more; anything short is left as it is. */
class ParcelNumberTest extends TestCase
{
    #[DataProvider('numbers')]
    public function test_a_merged_number_is_shortened(?string $number, ?string $short): void
    {
        app()->setLocale('ar');

        $this->assertSame($short, ParcelNumber::short($number));
    }

    /** @return array<string, array{string|null, string|null}> */
    public static function numbers(): array
    {
        return [
            'six merged' => ['1308+1309+1310+1314+1315+1316', '1308 و5 قطع أخرى'],
            'three, by comma' => ['10, 11, 12', '10 وقطعتان أخريان'],
            'twelve' => [implode('+', range(1, 12)), '1 و11 قطعة أخرى'],
            'two are read whole' => ['38,46', '38,46'],
            'a part' => ['99/4', '99/4'],
            'a letter' => ['2أ', '2أ'],
            'none recorded' => [null, null],
        ];
    }
}
