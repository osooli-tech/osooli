<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One recorded sale deed from the Ministry of Justice's open data.
 *
 * @property string $ref_no
 * @property string $district
 * @property string $classification
 * @property Carbon $deal_date
 * @property string $price
 * @property string $area
 * @property string $price_per_m2
 */
class MarketTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'source', 'ref_no', 'region', 'city', 'district', 'region_key', 'city_key', 'district_key',
        'classification', 'deal_date', 'price', 'area', 'price_per_m2',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['deal_date' => 'date'];
    }
}
