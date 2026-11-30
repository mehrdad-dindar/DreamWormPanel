<?php

namespace Database\Seeders;

use App\Models\PartnerProfile;
use App\Models\User;
use Illuminate\Database\Seeder;

class PartnerProfileSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'Mehrdad' => ['share' => 33.34, 'notes' => 'مدیر اجرایی و شریک'],
            'Kasra' => ['share' => 33.33, 'notes' => 'مسئول تولید و شریک'],
            'Yousef' => ['share' => 33.33, 'notes' => 'مسئول تدارکات، فروش حضوری و شریک'],
        ];

        foreach ($defaults as $name => $meta) {
            $user = User::where('name', $name)->first();
            if (! $user) {
                continue;
            }

            PartnerProfile::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'ownership_share_pct' => $meta['share'],
                    'hourly_rate_toman' => 0,
                    'management_allowance_toman' => 0,
                    'is_active' => true,
                    'notes' => $meta['notes'],
                ]
            );
        }
    }
}
