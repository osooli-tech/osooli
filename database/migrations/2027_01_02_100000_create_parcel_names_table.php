<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an owner calls a parcel ("أرض الوالد"). Kept per owner, not on the
 * parcel: partners may each use a name of their own, and a buyer must not
 * inherit the seller's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcel_names', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();

            $table->unique(['owner_id', 'parcel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_names');
    }
};
