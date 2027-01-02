<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use App\Models\AuditLog;
use App\Models\Parcel;
use App\Models\Valuation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what the valuation calculator worked out: every saved estimate goes
 * into the parcel's history — later set beside what the parcel actually sold
 * for, which is what a pricing model learns from — and staff may adopt one as
 * the parcel's recorded price.
 */
class ValuationRecorder
{
    /** Where the figure came from, beside the estimates the per-parcel service once made. */
    private const BASIS = 'calculator';

    /** @param array<string, mixed> $figures validated by SaveValuationRequest */
    public function save(Parcel $parcel, array $figures, ?int $userId, ?int $ownerId): Valuation
    {
        return Valuation::query()->create([
            'parcel_id' => $parcel->id,
            'user_id' => $userId,
            'owner_id' => $ownerId,
            'confidence' => (string) $figures['confidence'],
            'basis' => self::BASIS,
            'price_per_m2' => round((float) $figures['ppm'], 2),
            'value' => round((float) $figures['value'], 2),
            'inputs' => ['area' => (float) $figures['area'], 'district_ppm' => $figures['district_ppm'] ?? null, 'deals' => $figures['deals'] ?? null, 'trend' => $figures['trend'] ?? null, 'services' => $figures['services'] ?? null],
            'result' => ['value' => (float) $figures['value'], 'ppm' => (float) $figures['ppm'], 'low' => $figures['low'] ?? null, 'high' => $figures['high'] ?? null],
        ]);
    }

    /**
     * Where the parcel's recorded value came from, and the last estimate the
     * calculator saved for it — two figures that must never pass for one.
     * An estimate another owner saved is theirs and is left out.
     *
     * @param  list<int>  $ownerIds  the owners whose own estimates may be shown
     * @return array{recorded: array{text: string}, estimate: array{value: float, text: string}|null}
     */
    public function sources(Parcel $parcel, array $ownerIds): array
    {
        $saved = Valuation::query()->where('parcel_id', $parcel->id)->where('basis', self::BASIS)->whereNotNull('value')->latest('id');
        $adopted = $this->adopted($parcel, clone $saved);
        /** @var Valuation|null $latest */
        $latest = $saved->where(fn (Builder $q) => $q->whereNull('owner_id')->orWhereIn('owner_id', $ownerIds))->first();

        return [
            'recorded' => ['text' => $adopted !== null
                ? __('valuation.recorded_from_calculator', ['date' => $adopted->created_at?->format('Y-m-d') ?? '—'])
                : __('valuation.recorded_from_file', ['date' => $parcel->updated_at?->format('Y-m-d') ?? '—'])],
            'estimate' => $latest === null || $latest->is($adopted) ? null : [
                'value' => (float) $latest->value,
                'text' => __('valuation.estimate_from', ['date' => $latest->created_at?->format('Y-m-d') ?? '—']),
            ],
        ];
    }

    /**
     * The estimate staff made the parcel's price, while it still is the price.
     *
     * @param  Builder<Valuation>  $saved
     */
    private function adopted(Parcel $parcel, Builder $saved): ?Valuation
    {
        $wasAdopted = $parcel->parcel_price !== null
            && AuditLog::query()->where('action', 'valuation.adopt')->where('target_type', 'parcel')->where('target_id', $parcel->id)->exists();

        return $wasAdopted ? $saved->whereNull('owner_id')->where('value', $parcel->parcel_price)->first() : null;
    }

    /**
     * Saves the estimate and makes it the parcel's price per m² and total
     * price, so the parcel page, the home and the reports show it. Logged.
     *
     * @param  array<string, mixed>  $figures
     */
    public function adopt(Parcel $parcel, array $figures, int $userId, ?string $ip, ?string $agent): Valuation
    {
        return DB::transaction(function () use ($parcel, $figures, $userId, $ip, $agent): Valuation {
            $valuation = $this->save($parcel, $figures, $userId, null);
            $parcel->forceFill([
                'm_price' => round((float) $figures['ppm'], 2),
                'parcel_price' => round((float) $figures['value'], 2),
            ])->save();

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'valuation.adopt',
                'target_type' => 'parcel',
                'target_id' => $parcel->id,
                'ip_address' => $ip,
                'user_agent' => $agent === null ? null : mb_substr($agent, 0, 255),
            ]);

            return $valuation;
        });
    }
}
