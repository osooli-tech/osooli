<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use App\Models\AuditLog;
use App\Models\Parcel;
use App\Models\Valuation;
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
