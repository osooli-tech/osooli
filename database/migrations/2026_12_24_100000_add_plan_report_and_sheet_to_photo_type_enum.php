<?php

declare(strict_types=1);

use App\Support\Database\PortableSchema;
use App\Support\DatabaseEnum;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // No-ops on MariaDB, where the column is a VARCHAR.
        foreach (['المخطط', 'التقرير المساحي', 'الصحيفة العقارية'] as $value) {
            PortableSchema::addEnumValue('photo_type_enum', $value);
        }

        DatabaseEnum::forget('photo_type_enum');
    }

    /** Postgres cannot remove a value from an enum type; left as a no-op. */
    public function down(): void {}
};
