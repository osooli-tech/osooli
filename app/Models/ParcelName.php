<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The name one owner gave a parcel; seen and searched by that owner only.
 *
 * @property int $owner_id
 * @property int $parcel_id
 * @property string $name
 */
class ParcelName extends Model
{
    public const MAX_LENGTH = 60;

    protected $fillable = ['owner_id', 'parcel_id', 'name'];
}
