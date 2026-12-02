<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of the ministry's districts (city_key + district_key) that stands for
 * one of ours. A district may have several: the ministry spells and files
 * the same place in more than one way.
 */
class DistrictMarketLink extends Model
{
    protected $fillable = ['district_id', 'city_key', 'district_key', 'linked_by'];

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
