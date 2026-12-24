<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\EncryptedNationalId;
use App\Enums\DeedStatus;
use App\Support\Concerns\Archivable;
use App\Support\NationalId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Land owner. Authenticates only through the mobile API (Sanctum tokens) —
 * dashboard users live in the separate `users` table.
 *
 * @property int $id
 * @property string $name
 * @property string|null $national_id
 * @property string|null $phone
 * @property string|null $phone_normalized
 * @property string|null $email
 * @property string|null $whatsapp
 */
class Owner extends Authenticatable
{
    use Archivable, HasApiTokens;

    protected $fillable = ['name', 'national_id', 'phone', 'email', 'whatsapp'];

    /** The fingerprint is for lookups only; it never leaves the server. */
    protected $hidden = ['national_id_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        // Stored encrypted; the cast also keeps national_id_hash in step.
        return ['national_id' => EncryptedNationalId::class];
    }

    /**
     * Whether another owner (archived ones included) already has this number.
     * The database enforces the same through the unique index on the
     * fingerprint; this is the readable answer for a form.
     */
    public static function nationalIdTaken(?string $nationalId, ?int $exceptId = null): bool
    {
        $hash = NationalId::hash($nationalId);

        return $hash !== null && self::withTrashed()
            ->where('national_id_hash', $hash)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    protected static function booted(): void
    {
        // Keep the indexed lookup column in sync with every phone change.
        static::saving(function (Owner $owner): void {
            $owner->phone_normalized = $owner->phone === null
                ? null
                : (self::normalisePhone($owner->phone) ?: null);
        });
    }

    /**
     * Reduces any accepted phone format (05…, +9665…, 009665…) to one
     * comparable national form: digits only, country prefix and leading
     * zeros stripped.
     */
    public static function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        foreach (['00966', '966'] as $prefix) {
            if (str_starts_with($digits, $prefix)) {
                $digits = substr($digits, strlen($prefix));
                break;
            }
        }

        return ltrim($digits, '0');
    }

    /** Every deed this owner has ever been linked to — includes a deed a
     *  parcel has since been re-issued past (e.g. a sale or gift transfer),
     *  so this alone cannot answer "what does this owner hold today". */
    /** @return BelongsToMany<Deed, $this> */
    public function deeds(): BelongsToMany
    {
        return $this->belongsToMany(Deed::class, 'deed_owners')
            ->withPivot('ownership_share', 'source_gdb_id')
            ->withTimestamps();
    }

    /**
     * This owner's deeds that hold their parcel today, by the rule of
     * Parcel::heldDeed(): the latest not marked Old, else the latest. A deed
     * superseded by a newer one, or on an archived parcel, drops out.
     *
     * @return BelongsToMany<Deed, $this>
     */
    public function currentDeeds(): BelongsToMany
    {
        $relation = $this->deeds();

        // Query\Builder, not Eloquent\Builder: "d2" is a bare SQL alias for
        // the subquery, not a model Larastan can check columns against.
        $relation->getQuery()->whereHas('parcel')->where('deeds.id', '=', function (\Illuminate\Database\Query\Builder $query): void {
            $query->select('d2.id')
                ->from('deeds as d2')
                ->whereColumn('d2.parcel_id', 'deeds.parcel_id')
                ->whereNull('d2.deleted_at')
                ->orderByRaw('CASE WHEN d2.deed_status = ? THEN 1 ELSE 0 END', [DeedStatus::Old->value])
                ->orderByDesc('d2.id')
                ->limit(1);
        });

        return $relation;
    }

    /** @return HasMany<OwnerPortfolio, $this> */
    public function portfolios(): HasMany
    {
        return $this->hasMany(OwnerPortfolio::class);
    }

    /**
     * The portal accounts that open this owner, pending ones included.
     *
     * @return HasMany<PortalAccountOwner, $this>
     */
    public function portalGrants(): HasMany
    {
        return $this->hasMany(PortalAccountOwner::class);
    }

    /** @return HasMany<DeedOwner, $this> */
    public function deedOwners(): HasMany
    {
        return $this->hasMany(DeedOwner::class);
    }

    /** @return HasMany<ModificationRequest, $this> */
    public function modificationRequests(): HasMany
    {
        return $this->hasMany(ModificationRequest::class, 'requested_by');
    }

    /**
     * Every parcel naming this owner as its parent owner, whoever holds it.
     *
     * @return HasMany<Parcel, $this>
     */
    /** @var list<int>|null see standingFor() */
    private ?array $holderGroup = null;

    /** @var list<int>|null one portfolio's parcels the portal is narrowed to, for this request only */
    private ?array $parcelFocus = null;

    public function parcelsUnderParent(): HasMany
    {
        return $this->hasMany(Parcel::class, 'parent_owner_id');
    }

    /**
     * Parcels held under this owner but in someone else's name
     * (parcels.parent_owner_id). One they still hold themselves is simply
     * theirs and is left to parcels().
     *
     * @return Builder<Parcel>
     */
    public function linkedParcels(): Builder
    {
        return Parcel::where('parent_owner_id', $this->getKey())
            ->whereNotIn('parcels.id', $this->parcels()->select('parcels.id'));
    }

    /**
     * Parcels this owner currently holds, reached through each parcel's
     * held deed (not just any deed they have ever been linked to) — a
     * parcel re-issued to a new owner must stop counting toward the old one.
     * An Old deed still holds the parcel until a newer one is on record.
     *
     * Every API read must start from here so an owner can only ever see
     * their own parcels.
     *
     * @return Builder<Parcel>
     */
    public function parcels(): Builder
    {
        $ids = $this->holderIds();

        return Parcel::whereHas(
            'heldDeed.owners',
            fn (Builder $query) => $query->whereIn($query->qualifyColumn('id'), $ids)
        )->when($this->parcelFocus !== null, fn (Builder $query) => $query->whereIn('parcels.id', $this->parcelFocus));
    }

    /**
     * Narrows what this owner reads to some of their parcels — one portfolio
     * on the portal home. Never widens: parcels() still requires holding them.
     *
     * @param  list<int|string>|null  $parcelIds  null lifts the narrowing
     */
    public function focusOn(?array $parcelIds): static
    {
        $this->parcelFocus = $parcelIds === null ? null : array_map('intval', $parcelIds);

        return $this;
    }

    /** @return list<int>|null */
    public function parcelFocus(): ?array
    {
        return $this->parcelFocus;
    }

    /**
     * For one request, let this owner stand for every owner a portal account
     * opens — a family, or a company acting for them — so the home, the
     * parcel list, the map and the documents read all their land at once.
     * Kept off the model's attributes: it is never saved. A parcel itself is
     * always opened as the one owner who holds it (PortalContext::actAsHolderOf).
     *
     * @param  list<int>  $ownerIds
     */
    public function standingFor(array $ownerIds): static
    {
        $ids = array_values(array_unique(array_map('intval', $ownerIds)));
        $this->holderGroup = $ids === [(int) $this->getKey()] ? null : $ids;

        return $this;
    }

    /** @return list<int> the owners whose land this owner reads as theirs: themselves, or the account's whole set */
    public function holderIds(): array
    {
        return $this->holderGroup ?? [(int) $this->getKey()];
    }

    public function standsForMany(): bool
    {
        return $this->holderGroup !== null;
    }
}
