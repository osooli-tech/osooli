<?php

declare(strict_types=1);

namespace App\Services\Owner;

use App\Enums\ModificationRequestStatus;
use App\Models\ModificationRequest;
use App\Models\Owner;
use App\Models\Parcel;

/**
 * Creates an owner's request to change a parcel field.
 *
 * Synced tables are read-only on our side, so a change is recorded as a request
 * for review rather than written straight onto the parcel.
 */
class ModificationRequestCreator
{
    /** Fields that live on the deed rather than the parcel. */
    private const DEED_FIELDS = ['deed_status', 'deed_class', 'deed_no'];

    /** Fields of the parcel's survey decision. */
    private const DECISION_FIELDS = ['qrar_no', 'report_no'];

    public function create(Owner $owner, Parcel $parcel, string $fieldName, string $newValue, ?string $notes): ModificationRequest
    {
        return ModificationRequest::create([
            'parcel_id' => $parcel->id,
            'requested_by' => $owner->getKey(),
            'field_name' => $fieldName,
            // Snapshot the value at request time, for the reviewer's context.
            'old_value' => $this->currentValue($parcel, $fieldName),
            'new_value' => $newValue,
            'status' => ModificationRequestStatus::Pending->value,
            'notes' => $notes,
        ]);
    }

    private function currentValue(Parcel $parcel, string $fieldName): ?string
    {
        $value = match (true) {
            in_array($fieldName, self::DEED_FIELDS, true) => $parcel->latestDeed?->{$fieldName},
            $fieldName === 'deed_date' => $parcel->latestDeed?->deed_date_hijri,
            $fieldName === 'measured_area' => $parcel->boundary?->measured_area,
            $fieldName === 'boundaries' => $this->bordersInWords($parcel),
            in_array($fieldName, self::DECISION_FIELDS, true) => $parcel->surveyDecisions->first()?->{$fieldName},
            default => $parcel->{$fieldName},
        };

        return $value === null ? null : (string) $value;
    }

    private function bordersInWords(Parcel $parcel): ?string
    {
        $sides = array_filter(array_map(
            static fn (string $side): ?string => $parcel->boundary?->{$side},
            ['n_border', 's_border', 'e_border', 'w_border'],
        ));

        return $sides === [] ? null : mb_substr(implode(' · ', $sides), 0, 255);
    }
}
