<?php

namespace App\Console\Commands;

use App\Models\InventoryMovement;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class SetBranStockCommand extends Command
{
    protected $signature = 'farm:set-bran-stock {kg : Actual physical bran stock currently in warehouse (kg)} {--notes= : Optional note}';

    protected $description = 'Set exact physical bran warehouse stock as an adjustment baseline';

    public function handle(): int
    {
        $targetKg = round(max(0, (float) $this->argument('kg')), 2);
        $currentLogged = round(InventoryMovement::currentStockKg(InventoryMovement::ITEM_BRAN), 2);
        $delta = round($targetKg - $currentLogged, 2);

        InventoryMovement::create([
            'item' => InventoryMovement::ITEM_BRAN,
            'movement_type' => InventoryMovement::TYPE_ADJUSTMENT,
            'quantity_kg' => abs($delta),
            'signed_quantity_kg' => $delta,
            'reference_type' => 'manual_audit',
            'movement_date' => JalaliHelper::today()->toDateString(),
            'notes' => $this->option('notes') ?: "تعدیل موجودی واقعی انبار سبوس به {$targetKg} کیلوگرم",
        ]);

        $this->info("✅ موجودی واقعی انبار سبوس روی {$targetKg} کیلوگرم تنظیم شد (اختلاف ثبت‌شده: {$delta} کیلوگرم).");

        return self::SUCCESS;
    }
}
