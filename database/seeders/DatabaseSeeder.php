<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ShieldSeeder::class,
            RoleSeeder::class,
            UserSeeder::class,
            BreederTraySeeder::class,
            FarmPermissionsSeeder::class,
            PartnerProfileSeeder::class,
        ]);
    }
}
