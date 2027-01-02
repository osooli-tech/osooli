<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The valuation model's coefficients, one row, tuned by staff. Anything not
 * stored falls back to its default, so a new coefficient never needs a migration.
 *
 * @property array<string, float>|null $coefficients
 */
class ValuationSetting extends Model
{
    /** @var array<string, float> */
    public const DEFAULTS = [
        'monthly_growth' => 0.3,      // % a month, brings an older sale to today
        'offer_discount' => 5.0,      // % off an asking price, a listing is not a sale
        'area_elasticity' => 8.0,     // % per unit of ln(area ratio): bigger plots sell for less a metre
        'frontage_step' => 4.0,       // % for each street side beyond the first
        'street_per_m' => 0.5,        // % per metre of the widest street over the typical one
        'typical_street' => 15.0,     // m
        'corner' => 7.0,              // % for a corner plot
        'irregular_shape' => 10.0,    // % off an irregular plot
        'services_point' => 0.1,      // % per point of services score over the neutral 50
        'max_adjustment' => 15.0,     // % cap on the plot's own adjustments, either way
        'min_deals' => 8.0,           // fewer sales than this and the estimate widens its net
        'first_months' => 12.0,       // the first look back, from the last recorded sale
        'recent_months' => 24.0,      // the next, when that year has too few sales
        'max_months' => 72.0,         // the furthest look back
    ];

    protected $fillable = ['coefficients'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['coefficients' => 'array'];
    }

    /** @return array<string, float> */
    public static function current(): array
    {
        $row = static::query()->first();
        $stored = $row instanceof self ? ($row->coefficients ?? []) : [];

        return array_map('floatval', array_intersect_key($stored, self::DEFAULTS)) + self::DEFAULTS;
    }
}
