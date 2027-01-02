<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One estimate of a parcel's value: what went in and what came out, kept so
 * the history can be read back and, later, compared with what it sold for.
 *
 * @property array<string, mixed> $inputs
 * @property array<string, mixed> $result
 * @property Carbon|null $created_at
 */
class Valuation extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['parcel_id', 'user_id', 'owner_id', 'confidence', 'basis', 'price_per_m2', 'value', 'inputs', 'result'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inputs' => 'array', 'result' => 'array'];
    }

    /** @return BelongsTo<Parcel, $this> */
    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }
}
