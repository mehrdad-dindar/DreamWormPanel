<?php

namespace Database\Seeders;

use App\Models\BankAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

class BankAccountSeeder extends Seeder
{
    public function run(): void
    {
        $accountNumber = (string) config('services.bank_sms.default_account_number', '301470009932893001');
        $sender = (string) config('services.bank_sms.default_sender', 'B.QMEHRIRAN');

        $defaultUser = User::role(User::ROLE_SUPERVISOR)->first()
            ?? User::role(User::ROLE_SALES)->first()
            ?? User::first();

        BankAccount::firstOrCreate(
            ['account_number' => $accountNumber],
            [
                'title' => 'حساب اصلی کارگاه (مهر ایران)',
                'bank_name' => 'بانک قرض‌الحسنه مهر ایران',
                'sender_name' => $sender,
                'currency_unit' => BankAccount::CURRENCY_RIAL,
                'default_user_id' => $defaultUser?->id,
                'is_active' => true,
                'notes' => 'ایجادشده خودکار از تنظیمات اولیه .env',
            ]
        );
    }
}
