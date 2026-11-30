<?php

namespace App\Filament\Pages;

use App\Models\PartnerProfile;
use App\Models\User;
use App\Services\PartnerSettlementService;
use App\Support\JalaliHelper;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class PartnerSettlementPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;
    protected static string|UnitEnum|null $navigationGroup = 'گزارش‌های مالی و تحلیلی';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'تسویه حساب شرکا و دستمزد';
    protected static ?string $title = 'داشبورد تسویه حساب شرکا و حقوق اجرایی';

    protected string $view = 'filament.pages.partner-settlement';

    public string $period = 'current_month';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([
            'super_admin',
            User::ROLE_SUPERVISOR,
            User::ROLE_SALES,
            User::ROLE_PARTNER,
        ]) ?? false;
    }

    public function setPeriod(string $period): void
    {
        $this->period = $period;
    }

    public function getReportData(): array
    {
        $today = JalaliHelper::today();

        [$start, $end] = match ($this->period) {
            'last_30_days' => [$today->copy()->subDays(29), $today],
            'last_90_days' => [$today->copy()->subDays(89), $today],
            'all_time' => [$today->copy()->subYears(5), $today],
            default => [verta()->startMonth()->toCarbon()->timezone(JalaliHelper::TIMEZONE)->startOfDay(), $today],
        };

        return app(PartnerSettlementService::class)->calculate($start, $end);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('configurePartnerTerms')
                ->label('تنظیم نرخ ساعتی و سهم شراکت')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('warning')
                ->visible(fn () => auth()->user()?->canAssignTasks() ?? false)
                ->schema([
                    Select::make('user_id')
                        ->label('شریک')
                        ->options(fn () => PartnerProfile::with('user')->get()->mapWithKeys(
                            fn (PartnerProfile $p) => [$p->user_id => $p->user?->respectfulName() ?? (string) $p->user_id]
                        ))
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set) {
                            $profile = PartnerProfile::where('user_id', $state)->first();
                            if ($profile) {
                                $set('ownership_share_pct', $profile->ownership_share_pct);
                                $set('hourly_rate_toman', $profile->hourly_rate_toman);
                                $set('management_allowance_toman', $profile->management_allowance_toman);
                            }
                        })
                        ->required(),
                    TextInput::make('ownership_share_pct')
                        ->label('درصد سهم شراکت (%)')
                        ->numeric()
                        ->step(0.01)
                        ->minValue(0)
                        ->maxValue(100)
                        ->required(),
                    TextInput::make('hourly_rate_toman')
                        ->label('نرخ پایه هر ساعت کارکرد (تومان)')
                        ->numeric()
                        ->minValue(0)
                        ->suffix('تومان')
                        ->required(),
                    TextInput::make('management_allowance_toman')
                        ->label('حق مسئولیت مدیریتی / تخصصی ماهانه (تومان)')
                        ->numeric()
                        ->minValue(0)
                        ->suffix('تومان')
                        ->required(),
                ])
                ->action(function (array $data) {
                    PartnerProfile::updateOrCreate(
                        ['user_id' => $data['user_id']],
                        [
                            'ownership_share_pct' => (float) $data['ownership_share_pct'],
                            'hourly_rate_toman' => (int) $data['hourly_rate_toman'],
                            'management_allowance_toman' => (int) $data['management_allowance_toman'],
                        ]
                    );

                    Notification::make()->success()->title('تعرفه و سهم شریک با موفقیت ذخیره شد')->send();
                }),
        ];
    }
}
