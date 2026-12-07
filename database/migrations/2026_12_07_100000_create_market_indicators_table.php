<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Real Estate General Authority's quarterly sales indicators: for each
 * city (and in some regions each district), each property type — land kept
 * apart from villas and flats — and each use, how many deeds, their value
 * and their area. What the land-price trend reads first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_indicators', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 10)->default('rega');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter');
            $table->string('region', 80);
            $table->string('city', 80);
            $table->string('district', 160)->default('');
            $table->string('region_key', 80);
            $table->string('city_key', 80);
            $table->string('district_key', 120)->default('');
            $table->string('property_type', 40);
            $table->string('land_use', 40)->default('');
            $table->unsignedInteger('deals');
            $table->decimal('total_value', 18, 2);
            $table->decimal('total_area', 16, 2);

            $table->unique(['source', 'year', 'quarter', 'region_key', 'city_key', 'district_key', 'property_type', 'land_use'], 'mi_unique');
            $table->index(['city_key', 'property_type', 'land_use'], 'mi_city_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_indicators');
    }
};
