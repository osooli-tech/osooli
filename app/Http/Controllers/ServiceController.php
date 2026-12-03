<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The service catalogue pages under "الخدمات" in the sidebar. All but the
 * valuation are informational, each view carrying its own content; the
 * valuation opens the owner's calculator on our own parcels.
 */
class ServiceController extends Controller
{
    public function surveyRequest(): View
    {
        return view('services.survey-request');
    }

    public function engineeringDesign(): View
    {
        return view('services.engineering-design');
    }

    public function solarEnergy(): View
    {
        return view('services.solar-energy');
    }

    public function municipal(): View
    {
        return view('services.municipal');
    }

    /** The owner's valuation calculator, on the parcels this person may see. */
    public function valuation(Request $request): View
    {
        return view('services.valuation', [
            'frame' => route('services.valuation.calculator', ['parcel' => $request->integer('parcel') ?: null]),
        ]);
    }

    public function investment(): View
    {
        return view('services.coming-soon', [
            'icon' => 'trending_up',
            'title' => __('services.investment_title'),
            'description' => __('services.investment_description'),
        ]);
    }
}
