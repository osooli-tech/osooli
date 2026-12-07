<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\OtpController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExportDownloadController;
use App\Http\Controllers\GeoJsonController;
use App\Http\Controllers\ImportUploadController;
use App\Http\Controllers\LegalDocumentController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MapAppearanceSettingsController;
use App\Http\Controllers\MapLayerDownloadController;
use App\Http\Controllers\OwnerExportController;
use App\Http\Controllers\ParcelController;
use App\Http\Controllers\ParcelExportController;
use App\Http\Controllers\PresentationRequestController;
use App\Http\Controllers\ReferenceOptionsController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ValuationCalculatorController;
use App\Models\MapAppearanceSetting;
use App\Models\MapLayer;
use App\Support\Export\DeedGeoJsonExporter;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

// Locale switcher
Route::get('/locale/{lang}', [LocaleController::class, 'switch'])->name('locale.switch');

// Public landing page. Stays public even for a signed-in user — the header
// swaps its call to action for a link back to the dashboard instead.
Route::get('/', fn () => view('landing.index'))->name('landing');

// Demo request form, submitted from the landing page CTA modal.
Route::post('/presentation-requests', [PresentationRequestController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('presentation-requests.store');

// Legal pages (public — also linked from the mobile app). Content is
// CMS-managed and bilingual, so these need set.locale like every other page:
// without it the visitor's language switch has no effect here.
Route::middleware('set.locale')->group(function () {
    Route::get('/privacy-policy', [LegalDocumentController::class, 'show'])
        ->defaults('key', 'privacy')->name('privacy.policy');

    Route::get('/terms-of-use', [LegalDocumentController::class, 'show'])
        ->defaults('key', 'terms')->name('terms.of.use');
});

// OTP flow (after successful email + password)
Route::middleware('set.locale')->group(function () {
    Route::get('/otp', [OtpController::class, 'show'])->name('otp.show');
    Route::post('/otp/verify', [OtpController::class, 'verify'])->middleware('throttle:10,1')->name('otp.verify');
    Route::post('/otp/resend', [OtpController::class, 'resend'])->middleware('throttle:10,1')->name('otp.resend');
});

// Authenticated routes
Route::middleware(['auth', 'user.active', 'set.locale'])->group(function () {
    Route::get('/dashboard', fn () => view('dashboard', [
        'mapColors' => MapAppearanceSetting::current(),
        'customLayers' => ! auth()->user()?->can('map_layers.view') ? [] : MapLayer::query()->orderBy('name')->get()->map(fn (MapLayer $layer): array => [
            'id' => $layer->id,
            'name' => $layer->name,
            'color' => $layer->color,
            'geometry' => $layer->geometry_type,
            'visible' => $layer->visible_by_default,
            'url' => route('geo.layers.show', $layer),
        ])->all(),
    ]))->name('dashboard');

    // Parcels
    Route::get('/parcels', fn () => view('parcels.index'))->name('parcels.index');
    Route::get('/parcels/export/excel', [ParcelExportController::class, 'excel'])
        ->middleware('can:exports.create')->name('parcels.export.excel');
    Route::get('/parcels/export/pdf', [ParcelExportController::class, 'pdf'])
        ->middleware(['can:exports.create', 'report.locale'])->name('parcels.export.pdf');
    Route::get('/parcels/placement', fn () => view('parcels.placement'))
        ->middleware('can:parcels.placement')
        ->name('parcels.placement');
    Route::get('/parcels/{parcel}', [ParcelController::class, 'show'])->name('parcels.show');
    Route::get('/parcels/{parcel}/twin', [ParcelController::class, 'twin'])->name('parcels.twin');
    Route::get('/parcels/{parcel}/imagery', [ParcelController::class, 'imagery'])
        ->middleware('can:parcels.view')->name('parcels.imagery');
    Route::get('/parcels/{parcel}/imagery/timeline', [ParcelController::class, 'imageryTimeline'])
        ->middleware(['can:parcels.view', 'throttle:20,1'])->name('parcels.imagery.timeline');
    Route::get('/parcels/{parcel}/print', [ParcelController::class, 'print'])
        ->middleware('report.locale')->name('parcels.print');
    Route::get('/parcels/{parcel}/documents', [ParcelController::class, 'documents'])->name('parcels.documents');

    // Owners
    Route::get('/owners', fn () => view('owners.index'))->name('owners.index');
    Route::get('/owners/export/excel', [OwnerExportController::class, 'excel'])
        ->middleware('can:exports.create')->name('owners.export.excel');
    Route::get('/owners/{owner}/print', [OwnerExportController::class, 'pdf'])
        ->middleware(['can:exports.create', 'report.locale'])->name('owners.print');

    // Survey decisions
    Route::get('/survey-decisions', fn () => view('survey-decisions.index'))->name('survey-decisions.index');

    // Documents
    Route::get('/documents', fn () => view('documents.index'))->name('documents.index');
    // One PDF of many parcels' pages, split and filed page by page.
    Route::get('/documents/split', fn () => view('documents.split'))
        ->middleware('can:documents.split')
        ->name('documents.split');
    Route::get('/documents/{photo}/preview', [DocumentController::class, 'preview'])->name('documents.preview');
    Route::get('/documents/{photo}/download', [DocumentController::class, 'download'])
        ->middleware('can:documents.download')
        ->name('documents.download');

    // Modification Requests
    Route::get('/modification-requests', fn () => view('modification-requests.index'))
        ->middleware('can:modification_requests.view')
        ->name('modification-requests.index');

    Route::get('/listings', fn () => view('listings.index'))
        ->middleware('can:listings.view')
        ->name('listings.index');

    // Who signs in to the owner portal, and which owners each phone opens.
    Route::get('/portal-accounts', fn () => view('portal-accounts.index'))
        ->middleware('can:portal_accounts.view')
        ->name('portal-accounts.index');

    // Presentation (demo) Requests
    Route::get('/presentation-requests', fn () => view('presentation-requests.index'))
        ->middleware('can:presentation_requests.view')
        ->name('presentation-requests.index');

    // Service catalogue — informational pages, open to any signed-in user.
    Route::get('/services/survey-request', [ServiceController::class, 'surveyRequest'])
        ->name('services.survey-request');
    Route::get('/services/engineering-design', [ServiceController::class, 'engineeringDesign'])
        ->name('services.engineering-design');
    Route::get('/services/solar-energy', [ServiceController::class, 'solarEnergy'])
        ->name('services.solar-energy');
    Route::get('/services/valuation', [ServiceController::class, 'valuation'])
        ->name('services.valuation');
    // التقييم العقاري: the owner's calculator, fed with our parcels and the ministry's sales.
    Route::middleware('can:parcels.view')->prefix('services/valuation')->name('services.valuation.')->group(function (): void {
        Route::get('/calculator', [ValuationCalculatorController::class, 'calculator'])->name('calculator');
        Route::get('/parcels', [ValuationCalculatorController::class, 'parcels'])->name('parcels');
        Route::get('/parcels/{parcel}', [ValuationCalculatorController::class, 'parcel'])->middleware('throttle:30,1')->name('parcel');
        Route::post('/overpass', [ValuationCalculatorController::class, 'overpass'])->middleware('throttle:60,1')->name('overpass');
        Route::get('/map', [ValuationCalculatorController::class, 'map'])->name('map');
        Route::post('/parcels/{parcel}/save', [ValuationCalculatorController::class, 'save'])->middleware('throttle:30,1')->name('save');
        Route::post('/parcels/{parcel}/adopt', [ValuationCalculatorController::class, 'adopt'])->middleware('throttle:30,1')->name('adopt');
    });
    Route::get('/services/investment', [ServiceController::class, 'investment'])
        ->name('services.investment');
    Route::get('/services/municipal', [ServiceController::class, 'municipal'])
        ->name('services.municipal');

    // Users
    Route::get('/users', fn () => view('users.index'))->name('users.index');

    // Reference data (plans, districts, cities, regions, countries, offices)
    Route::get('/reference', fn () => view('reference.index'))
        ->middleware('can:reference.view')
        ->name('reference.index');
    Route::get('/reference/options/{source}', ReferenceOptionsController::class)
        ->middleware('can:reference.view')
        ->name('reference.options');

    // Bulk export — deeds with everything attached, as GeoJSON
    Route::get('/exports', fn () => view('exports.index'))
        ->middleware('can:exports.bulk')
        ->name('exports.index');
    Route::get('/exports/owners-without-deeds', [ExportDownloadController::class, 'ownersWithoutDeeds'])
        ->middleware('can:exports.bulk')
        ->name('exports.owners-without-deeds');
    Route::get('/exports/{id}/download', ExportDownloadController::class)
        ->middleware('can:exports.bulk')
        ->name('exports.download');

    // Import — the export's format back in, reviewed before anything is written
    Route::get('/imports', fn () => view('imports.index'))
        ->middleware('can:imports.run')
        ->name('imports.index');
    // Every column of the import file and no data: a form to fill in
    Route::get('/imports/template', fn (DeedGeoJsonExporter $exporter) => response($exporter->template(), 200, [
        'Content-Type' => 'application/geo+json; charset=UTF-8',
        'Content-Disposition' => 'attachment; filename="sokuki-import-sample.geojson"',
    ]))
        ->middleware('can:imports.run')
        ->name('imports.template');

    // Archive — archived parcels, deeds and owners, and restoring them
    Route::get('/archive', fn () => view('archive.index'))
        ->middleware('can:archive.view')
        ->name('archive.index');

    // Settings (Role Manager)
    Route::get('/settings', fn () => view('settings.index'))
        ->middleware('can:roles.manage')
        ->name('settings.index');

    // Database connections, primary database and sync
    Route::get('/settings/database', fn () => view('settings.database'))
        ->middleware('can:database.manage')
        ->name('settings.database');

    // Legal content editor
    Route::get('/settings/legal/{key}', [LegalDocumentController::class, 'edit'])
        ->middleware('can:roles.manage')->name('legal.edit');
    Route::post('/settings/legal/{key}', [LegalDocumentController::class, 'update'])
        ->middleware('can:roles.manage')->name('legal.update');

    // Audit Logs
    Route::get('/audit-logs', fn () => view('audit-logs.index'))
        ->middleware('can:audit_logs.view')
        ->name('audit-logs.index');

    // Profile
    Route::get('/profile', fn () => view('profile.index'))->name('profile.index');

    // GeoJSON API for map
    Route::get('/geo/parcels', [GeoJsonController::class, 'parcels'])->name('geo.parcels');
    Route::get('/geo/boundaries/{level}', [GeoJsonController::class, 'boundaries'])
        ->middleware('can:boundaries.view')->name('geo.boundaries');
    Route::get('/geo/layers/{layer}', [GeoJsonController::class, 'customLayer'])
        ->middleware('can:map_layers.view')->name('geo.layers.show');

    // Client-editable map colours (base layer fills + colour-by legend)
    Route::patch('/map-colors', [MapAppearanceSettingsController::class, 'update'])
        ->middleware('can:roles.manage')
        ->name('map-colors.update');

    // Custom map layers: their own permission, not the import's.
    Route::middleware('can:map_layers.manage')->group(function () {
        Route::get('/map-layers', fn () => view('imports.map-layers'))->name('map-layers.index');
        Route::get('/map-layers/{layer}/download', MapLayerDownloadController::class)->name('map-layers.download');
    });

    // Data import
    Route::middleware('can:imports.create')->group(function () {
        // The Geodatabase / document wizard. /imports itself is the review-and-
        // undo import of the export's own file (imports.index, above).
        Route::get('/imports/gdb', fn () => view('imports.gdb'))->name('imports.gdb');
        // A Geodatabase with every field the import reads, Arabic aliases and
        // coded value domains (database/data/templates/build_gdb_template.py).
        Route::get('/imports/gdb/template', function () {
            $template = resource_path('templates/sakuki-gdb-template.zip');
            abort_unless(is_file($template), 404);

            return response()->download($template, 'Sakuki_Template.gdb.zip');
        })->name('imports.gdb.template');
        Route::post('/imports/upload', [ImportUploadController::class, 'create'])->name('imports.upload.create');
        // {uuid} is constrained to the uuid shape so a malformed value 404s
        // at the router instead of reaching the "uuid" column's native
        // Postgres uuid type as a raw comparison value, which raises a SQL
        // error (visible to the client whenever APP_DEBUG is on) rather than
        // simply finding no match.
        Route::post('/imports/upload/{uuid}/chunk', [ImportUploadController::class, 'chunk'])
            ->name('imports.upload.chunk')->whereUuid('uuid');
        Route::post('/imports/upload/{uuid}/complete', [ImportUploadController::class, 'complete'])
            ->name('imports.upload.complete')->whereUuid('uuid');
    });

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
