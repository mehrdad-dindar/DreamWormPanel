<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Support\JalaliHelper;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class SalesOrderSyncService
{
    public function syncFromIncomeTransaction(
        User $recordedBy,
        Transaction $transaction,
        ?string $customerName,
        ?string $customerPhone,
        ?float $quantityKg = null,
        bool $deliverAtWorkshop = true
    ): ?array {
        if ($transaction->type !== Transaction::TYPE_INCOME) {
            return null;
        }

        $normalizedPhone = $this->normalizeIranPhone($customerPhone);
        $cleanName = filled($customerName) ? trim($customerName) : null;

        if ($normalizedPhone === null && $cleanName === null) {
            return null;
        }

        $customer = $this->findOrCreateCustomer($cleanName, $normalizedPhone);
        $product = $this->matchProductFromCategory($transaction->category, (string) $transaction->description);

        $order = Order::create([
            'customer_id' => $customer->id,
            'user_id' => $recordedBy->id,
            'price' => $transaction->amount,
            'deliver_type' => $deliverAtWorkshop,
            'status' => 'completed',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product?->id,
            'quantity' => ($quantityKg !== null && $quantityKg > 0) ? $quantityKg : 1.0,
            'custom_price' => true,
            'price' => $transaction->amount,
        ]);

        return [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'product_name' => $product?->name,
            'sms_active' => filled($customer->phone),
        ];
    }

    private function findOrCreateCustomer(?string $name, ?string $phone): User
    {
        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);

        if ($phone !== null) {
            $existingByPhone = User::where('phone', $phone)->first();
            if ($existingByPhone) {
                if (! $existingByPhone->hasRole('customer') && ! $existingByPhone->isFarmMember()) {
                    $existingByPhone->assignRole('customer');
                }

                return $existingByPhone;
            }
        }

        if ($name !== null) {
            $existingByName = User::role('customer')->where('name', $name)->first();
            if ($existingByName) {
                if ($phone !== null && blank($existingByName->phone)) {
                    $existingByName->update(['phone' => $phone]);
                }

                return $existingByName;
            }
        }

        $customer = User::create([
            'name' => $name ?? ('مشتری ' . ($phone ?? 'حضوری')),
            'phone' => $phone,
        ]);

        $customer->assignRole('customer');

        return $customer;
    }

    private function matchProductFromCategory(?string $category, string $description): ?Product
    {
        $haystack = trim(($category ?? '') . ' ' . $description);

        $keywordMap = [
            'خشک' => 'خشک',
            'زنده' => 'زنده',
            'فراس' => 'کود',
            'کود' => 'کود',
            'مولد' => 'سوسک',
            'سوسک' => 'سوسک',
            'سوپرورم' => 'سوپرورم',
        ];

        foreach ($keywordMap as $needle => $dbKeyword) {
            if (str_contains($haystack, $needle)) {
                $product = Product::where('name', 'like', "%{$dbKeyword}%")->first();
                if ($product) {
                    return $product;
                }
            }
        }

        return null;
    }

    public function normalizeIranPhone(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }

        $digits = JalaliHelper::toEnglishDigits($raw);
        $digits = preg_replace('/[^\d+]/', '', $digits) ?? '';

        if (Str::startsWith($digits, '+98')) {
            $digits = '0' . substr($digits, 3);
        } elseif (Str::startsWith($digits, '0098')) {
            $digits = '0' . substr($digits, 4);
        } elseif (Str::startsWith($digits, '98') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (Str::startsWith($digits, '9') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }

        return preg_match('/^0[1-9]\d{9}$/', $digits) === 1 ? $digits : null;
    }
}
