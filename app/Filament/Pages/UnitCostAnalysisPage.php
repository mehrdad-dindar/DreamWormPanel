<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\CostAnalysisService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class UnitCostAnalysisPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;
    protected static string|UnitEnum|null $navigationGroup = 'گزارش‌های مالی و تحلیلی';
    protected static ?int $navigationSort = 2;
    protected static ?string $navigationLabel = 'قیمت تمام‌شده هر کیلو لارو';
    protected static ?string $title = 'تحلیل بهای تمام‌شده هر ۱ کیلوگرم لارو (Cost per Kg)';

    protected string $view = 'filament.pages.unit-cost-analysis';

    public int $days = 30;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([
            'super_admin',
            User::ROLE_SUPERVISOR,
            User::ROLE_SALES,
            User::ROLE_PARTNER,
        ]) ?? false;
    }

    public function setDays(int $days): void
    {
        $this->days = $days;
    }

    public function getAnalysis(): array
    {
        return app(CostAnalysisService::class)->analyze($this->days);
    }
}
