<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('equipment_categories')) {
            Schema::create('equipment_categories', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->id();
                $table->string('name', 120)->collation('utf8mb4_0900_as_ci')->unique();
                $table->boolean('is_active')->default(true);
            });
            DB::statement('ALTER TABLE equipment_categories ADD CONSTRAINT chk_equipment_categories_is_active CHECK (is_active IN (0, 1))');
        }

        if (!Schema::hasColumn('equipment_types', 'category_id')) {
            Schema::table('equipment_types', function (Blueprint $table) {
                $table->foreignId('category_id')->nullable()->after('name')->constrained('equipment_categories');
            });
        }

        if (Schema::hasColumn('equipment_types', 'category')) {
            DB::statement("INSERT IGNORE INTO equipment_categories (name)
                SELECT MIN(TRIM(category)) FROM equipment_types
                WHERE category IS NOT NULL AND TRIM(category) <> ''
                GROUP BY TRIM(category) COLLATE utf8mb4_0900_as_ci");
            DB::statement('UPDATE equipment_types AS e
                JOIN equipment_categories AS c ON c.name = TRIM(e.category) COLLATE utf8mb4_0900_as_ci
                SET e.category_id = c.id');
            Schema::table('equipment_types', function (Blueprint $table) {
                $table->dropColumn('category');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('equipment_types', 'category')) {
            Schema::table('equipment_types', function (Blueprint $table) {
                $table->string('category', 120)->nullable()->after('name');
            });
        }

        if (Schema::hasColumn('equipment_types', 'category_id')) {
            DB::statement('UPDATE equipment_types AS e
                JOIN equipment_categories AS c ON c.id = e.category_id
                SET e.category = c.name');
            Schema::table('equipment_types', function (Blueprint $table) {
                $table->dropConstrainedForeignId('category_id');
            });
        }

        Schema::dropIfExists('equipment_categories');
    }
};
