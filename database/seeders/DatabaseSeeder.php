<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database for BRISE Coffee Shop Jember.
     */
    public function run(): void
    {
        $this->call([
            UserAndTableSeeder::class,
            InventoryAndMenuSeeder::class,
            HistoricalSalesSeeder::class,
            ForecastAndAgentSeeder::class,
        ]);
    }
}
