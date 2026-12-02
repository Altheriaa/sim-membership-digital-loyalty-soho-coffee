<?php

namespace Database\Seeders;

use App\Models\MenuCategory;
use App\Models\Tier;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed development data. In production, default dev staff accounts are never seeded
     * and existing cafe tiers/menus are never overwritten.
     */
    public function run(): void
    {
        if (! app()->isProduction()) {
            $this->call([
                StaffSeeder::class,
                LoyaltySeeder::class,
                MenuSeeder::class,
            ]);

            return;
        }

        if (Tier::query()->doesntExist()) {
            $this->call(LoyaltySeeder::class);
        }

        if (MenuCategory::query()->doesntExist()) {
            $this->call(MenuSeeder::class);
        }
    }
}
