<?php

declare(strict_types=1);

use App\Http\Controllers\GeoJsonController as InternalGeoJsonController;
use App\Http\Controllers\Portal\AccountController;
use App\Http\Controllers\Portal\AuthController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\DocumentController;
use App\Http\Controllers\Portal\GeoJsonController;
use App\Http\Controllers\Portal\LinkedParcelController;
use App\Http\Controllers\Portal\ListingController;
use App\Http\Controllers\Portal\ModificationRequestController;
use App\Http\Controllers\Portal\ParcelController;
use App\Http\Controllers\Portal\ParcelNameController;
use App\Http\Controllers\Portal\ParcelPhotoController;
use App\Http\Controllers\Portal\ProfileController;
use App\Http\Controllers\Portal\ServiceController;
use App\Http\Controllers\Portal\ValuationCalculatorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Owner web portal
|--------------------------------------------------------------------------
|
| A read-only, browser-based view of an owner's own data — the same phone
| + OTP sign-in the mobile app uses, through the `owner` guard (session),
| entirely separate from the dashboard's `web` guard and the mobile app's
| `sanctum` tokens. Every route here is namespaced `portal.*` and prefixed
| `/portal` so it can never collide with the internal dashboard's routes.
|
*/

Route::prefix('portal')->name('portal.')->middleware('set.locale')->group(function (): void {
    Route::middleware('guest:owner')->group(function (): void {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'requestOtp'])->middleware('throttle:10,1')->name('login.submit');
        Route::get('/otp', [AuthController::class, 'showOtp'])->name('otp');
        Route::post('/otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('otp.verify');
        Route::post('/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:10,1')->name('otp.resend');
    });

    Route::middleware(['auth:owner', 'portal.account'])->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        // An account that opens several owners moves between them.
        Route::post('/switch/{owner}', [AccountController::class, 'switch'])->whereNumber('owner')->name('switch');
        Route::get('/overview', [AccountController::class, 'overview'])->name('overview');
        Route::get('/overview/map', [AccountController::class, 'overviewMap'])->name('overview.map');

        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/parcels', [ParcelController::class, 'index'])->name('parcels.index');
        Route::get('/parcels/{parcel}', [ParcelController::class, 'show'])->name('parcels.show');
        Route::get('/parcels/{parcel}/twin', [ParcelController::class, 'twin'])->name('parcels.twin');
        Route::get('/parcels/{parcel}/imagery', [ParcelController::class, 'imagery'])->name('parcels.imagery');
        Route::get('/parcels/{parcel}/imagery/timeline', [ParcelController::class, 'imageryTimeline'])
            ->middleware('throttle:20,1')->name('parcels.imagery.timeline');
        Route::get('/parcels/{parcel}/print', [ParcelController::class, 'print'])->name('parcels.print');

        Route::get('/geo/parcels', [GeoJsonController::class, 'parcels'])->name('geo.parcels');
        // Administrative boundaries are public reference geometry, not owner data — the dashboard's own endpoint serves them.
        Route::get('/geo/boundaries/{level}', [InternalGeoJsonController::class, 'boundaries'])->name('geo.boundaries');

        Route::prefix('services')->name('services.')->group(function (): void {
            Route::get('/survey-request', [ServiceController::class, 'surveyRequest'])->name('survey-request');
            Route::get('/engineering-design', [ServiceController::class, 'engineeringDesign'])->name('engineering-design');
            Route::get('/solar-energy', [ServiceController::class, 'solarEnergy'])->name('solar-energy');
            Route::get('/valuation', [ServiceController::class, 'valuation'])->name('valuation');
            Route::get('/valuation/calculator', [ValuationCalculatorController::class, 'calculator'])->name('valuation.calculator');
            Route::get('/valuation/parcels', [ValuationCalculatorController::class, 'parcels'])->name('valuation.parcels');
            Route::get('/valuation/parcels/{parcel}', [ValuationCalculatorController::class, 'parcel'])->middleware('throttle:30,1')->name('valuation.parcel');
            Route::post('/valuation/overpass', [ValuationCalculatorController::class, 'overpass'])->middleware('throttle:60,1')->name('valuation.overpass');
            Route::get('/valuation/map', [ValuationCalculatorController::class, 'map'])->name('valuation.map');
            Route::post('/valuation/parcels/{parcel}/save', [ValuationCalculatorController::class, 'save'])->middleware('throttle:30,1')->name('valuation.save');
            Route::get('/investment', [ServiceController::class, 'investment'])->name('investment');
            Route::get('/municipal', [ServiceController::class, 'municipal'])->name('municipal');
        });

        // Parcels held under the owner but in someone else's name (parcels.parent_owner_id).
        Route::get('/linked', [LinkedParcelController::class, 'index'])->name('linked.index');
        Route::get('/linked/{parcel}', [LinkedParcelController::class, 'show'])->name('linked.show');

        // Parcels owners offer for sale, shown to the others once staff approve them.
        Route::middleware('listings.enabled')->group(function (): void {
            Route::get('/market', [ListingController::class, 'index'])->name('listings.index');
            Route::get('/market/{listing}', [ListingController::class, 'show'])->name('listings.show');
            Route::post('/market/{listing}/interest', [ListingController::class, 'interest'])->middleware(['portal.manage', 'throttle:10,1'])->name('listings.interest');
            Route::post('/parcels/{parcel}/listing', [ListingController::class, 'store'])->middleware(['portal.manage:sell', 'throttle:10,1'])->name('parcels.listing.store');
            Route::delete('/listings/{listing}', [ListingController::class, 'destroy'])->middleware('portal.manage:sell')->name('listings.destroy');
        });

        Route::get('/documents', [DocumentController::class, 'list'])->middleware('portal.manage:documents')->name('documents.index');
        Route::get('/modification-requests', [ModificationRequestController::class, 'index'])->name('modification-requests.index');
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        Route::put('/profile', [ProfileController::class, 'update'])->middleware('portal.manage:self')->name('profile.update');

        Route::post('/parcels/{parcel}/photos', [ParcelPhotoController::class, 'store'])->middleware(['portal.manage:upload_photos', 'throttle:10,1'])->name('parcels.photos.store');
        Route::post('/parcels/{parcel}/documents', [ParcelPhotoController::class, 'storeDocument'])->middleware(['portal.manage:upload_photos', 'throttle:10,1'])->name('parcels.documents.store');
        Route::put('/parcels/{parcel}/name', [ParcelNameController::class, 'update'])->middleware('portal.manage')->name('parcels.name.update');
        Route::post('/parcels/{parcel}/modification-requests', [ModificationRequestController::class, 'store'])->middleware('portal.manage:request_changes')->name('parcels.modification-requests.store');
        Route::get('/parcels/{parcel}/documents', [DocumentController::class, 'index'])->middleware('portal.manage:documents')->name('parcels.documents');
        Route::get('/documents/{photo}/preview', [DocumentController::class, 'preview'])->middleware('portal.manage:documents')->name('documents.preview');
        Route::get('/documents/{photo}/download', [DocumentController::class, 'download'])->middleware('portal.manage:documents')->name('documents.download');
    });
});
