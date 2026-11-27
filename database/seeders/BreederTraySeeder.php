<?php

namespace Database\Seeders;

use App\Models\BreederTray;
use Illuminate\Database\Seeder;

class BreederTraySeeder extends Seeder
{
    public function run(): void
    {
        $targetBoxes = (int) config('farm.breeding.target_breeder_boxes', 50);

        for ($trayNumber = 1; $trayNumber <= $targetBoxes; $trayNumber++) {
            BreederTray::firstOrCreate(
                ['tray_number' => $trayNumber],
                [
                    'status' => BreederTray::STATUS_EMPTY,
                    'egg_harvest_count' => 0,
                    'grams_per_tray' => 0,
                ]
            );
        }
    }
}
