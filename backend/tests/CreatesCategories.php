<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

trait CreatesCategories
{
    private function categoryId(string $name, bool $active = true): int
    {
        DB::table('equipment_categories')->insertOrIgnore(['name' => $name, 'is_active' => $active]);

        return (int) DB::table('equipment_categories')->where('name', $name)->value('id');
    }
}
