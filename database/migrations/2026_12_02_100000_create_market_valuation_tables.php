<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Land valuation from recorded market sales:
 *  - market_transactions: the Ministry of Justice's published sale deeds,
 *    one row per deed, with match keys normalised for Arabic spelling;
 *  - district_market_links: which of the ministry's districts stand for each
 *    of our districts (the ministry files by governorate, we by town);
 *  - valuations: every estimate made, what went in and what came out;
 *  - valuation_settings: the adjustment coefficients staff may tune.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 10)->default('moj');
            $table->string('ref_no', 40);
            $table->string('region', 80);
            $table->string('city', 80);
            $table->string('district', 160);
            $table->string('region_key', 80);
            $table->string('city_key', 80);
            $table->string('district_key', 120);
            $table->string('classification', 20);
            $table->date('deal_date');
            $table->decimal('price', 16, 2);
            $table->decimal('area', 14, 2);
            $table->decimal('price_per_m2', 12, 2);

            $table->unique(['source', 'ref_no']);
            $table->index(['district_key', 'classification', 'deal_date'], 'mt_district_idx');
            $table->index(['city_key', 'classification', 'deal_date'], 'mt_city_idx');
            $table->index(['region_key', 'district_key'], 'mt_region_idx');
        });

        Schema::create('district_market_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->string('city_key', 80);
            $table->string('district_key', 120);
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['district_id', 'city_key', 'district_key'], 'dml_unique');
        });

        Schema::create('valuations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained()->nullOnDelete();
            $table->string('confidence', 20);
            $table->string('basis', 20);
            $table->decimal('price_per_m2', 12, 2)->nullable();
            $table->decimal('value', 16, 2)->nullable();
            $table->json('inputs');
            $table->json('result');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['parcel_id', 'created_at']);
        });

        Schema::create('valuation_settings', function (Blueprint $table): void {
            $table->id();
            $table->json('coefficients')->nullable();
            $table->timestamps();
        });

        // Linking districts and tuning the model goes to whoever may run imports (admins and managers).
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('valuations.manage', 'web');
        foreach (Role::query()->where('guard_name', 'web')->get() as $role) {
            if (Permission::query()->where('name', 'imports.run')->exists() && $role->hasPermissionTo('imports.run')) {
                $role->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('valuation_settings');
        Schema::dropIfExists('valuations');
        Schema::dropIfExists('district_market_links');
        Schema::dropIfExists('market_transactions');
        Permission::query()->where('name', 'valuations.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
