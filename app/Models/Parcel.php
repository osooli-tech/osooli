<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeedStatus;
use App\Support\Concerns\Archivable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $parcel_no
 * @property string|null $geo_id
 * @property string|null $asset_type
 * @property string|null $land_transaction
 * @property string|null $allocation_method
 * @property string|null $fall_in
 * @property string|null $source_gdb_id
 */
class Parcel extends Model
{
    use Archivable;

    protected $fillable = [
        'parcel_no',
        'geo_id',
        'plan_id',
        'parent_parcel_id',
        'parent_owner_id',
        'geom',
        'asset_type',
        'land_transaction',
        'allocation_method',
        'fall_in',
        'source_gdb_id',
        'last_synced_at',
        'm_price',
        'parcel_price',
    ];

    /**
     * The raw geometry is never serialised: PostGIS hands it back as hex, but
     * MariaDB as binary WKB, which would break any JSON it landed in. Code
     * that needs the shape selects ST_AsGeoJSON(geom) explicitly.
     */
    protected $hidden = [
        'geom',
    ];

    protected function casts(): array
    {
        return [
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    // The parent building/land this sub-unit (apartment) belongs to
    /** @return BelongsTo<Parcel, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Parcel::class, 'parent_parcel_id');
    }

    // Sub-units (apartments) contained within this parcel
    /** @return HasMany<Parcel, $this> */
    public function subUnits(): HasMany
    {
        return $this->hasMany(Parcel::class, 'parent_parcel_id');
    }

    /**
     * The owner this parcel stays under although its deed is in another name
     * (land handed to a child, a holding under its founder). Not ownership:
     * it only lets that owner go on seeing the parcel in the portal.
     *
     * @return BelongsTo<Owner, $this>
     */
    public function parentOwner(): BelongsTo
    {
        return $this->belongsTo(Owner::class, 'parent_owner_id');
    }

    /** @return HasMany<Deed, $this> */
    public function deeds(): HasMany
    {
        return $this->hasMany(Deed::class);
    }

    // Most recent deed regardless of status — used in list views
    /** @return HasOne<Deed, $this> */
    public function latestDeed(): HasOne
    {
        return $this->hasOne(Deed::class)->latestOfMany();
    }

    // Active deed only (status = Updated) — used where status filtering matters
    /** @return HasOne<Deed, $this> */
    public function currentDeed(): HasOne
    {
        return $this->hasOne(Deed::class)->ofMany(
            ['id' => 'max'],
            fn (Builder $query) => $query->where('deed_status', DeedStatus::Updated->value),
        );
    }

    // The deed the parcel is held under: the latest one not marked Old, or,
    // when every deed is Old, the latest of them — an Old deed is superseded
    // only by a newer one on record, never by its status alone.
    /** @return HasOne<Deed, $this> */
    public function heldDeed(): HasOne
    {
        return $this->hasOne(Deed::class)->ofMany(
            ['id' => 'max'],
            fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('deed_status', DeedStatus::Updated->value)
                ->orWhereNull('deed_status')
                ->orWhereNotExists(fn (\Illuminate\Database\Query\Builder $newer) => $newer
                    ->selectRaw('1')
                    ->from('deeds as d2')
                    ->whereColumn('d2.parcel_id', 'deeds.parcel_id')
                    ->whereNull('d2.deleted_at')
                    ->where(fn (\Illuminate\Database\Query\Builder $s) => $s
                        ->where('d2.deed_status', DeedStatus::Updated->value)
                        ->orWhereNull('d2.deed_status')))),
        );
    }

    /** @return HasOne<ParcelBoundary, $this> */
    public function boundary(): HasOne
    {
        return $this->hasOne(ParcelBoundary::class);
    }

    /** @return HasMany<ParcelName, $this> each owner's own name for it: always narrow to the owner reading */
    public function names(): HasMany
    {
        return $this->hasMany(ParcelName::class);
    }

    /** @return HasMany<SurveyDecision, $this> */
    public function surveyDecisions(): HasMany
    {
        return $this->hasMany(SurveyDecision::class);
    }

    /** @return HasMany<ParcelPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ParcelPhoto::class);
    }

    /** @return HasMany<ModificationRequest, $this> */
    public function modificationRequests(): HasMany
    {
        return $this->hasMany(ModificationRequest::class);
    }

    /**
     * Shared search/filter logic — used by the parcels list page and both export formats.
     *
     * @param  Builder<Parcel>  $query
     * @return Builder<Parcel>
     */
    public function scopeFiltered(
        Builder $query,
        string $search = '',
        string $assetType = '',
        string $landTransaction = '',
        string $deedStatus = ''
    ): Builder {
        return $query
            ->when($search !== '', function (Builder $q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(function (Builder $inner) use ($term): void {
                    $inner->whereLike('parcel_no', $term)
                        ->orWhereHas('deeds', fn (Builder $d) => $d->whereLike('deed_no', $term));
                });
            })
            ->when($assetType !== '', fn (Builder $q) => $q->where('asset_type', $assetType))
            ->when($landTransaction !== '', fn (Builder $q) => $q->where('land_transaction', $landTransaction))
            ->when($deedStatus !== '', fn (Builder $q) => $q->whereHas('deeds', fn (Builder $d) => $d->where('deed_status', $deedStatus)));
    }
}
