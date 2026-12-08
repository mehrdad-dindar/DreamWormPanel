<?php

namespace App\Filament\Resources\BankSmsLogs;

use App\Filament\Resources\BankSmsLogs\Pages\ListBankSmsLogs;
use App\Models\BankSmsLog;
use App\Models\User;
use App\Support\JalaliHelper;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class BankSmsLogResource extends Resource
{
    protected static ?string $model = BankSmsLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;
    protected static string|UnitEnum|null $navigationGroup = 'گزارش‌های مالی و تحلیلی';
    protected static ?int $navigationSort = 4;
    protected static ?string $navigationLabel = 'لاگ پیامک‌های بانکی';
    protected static ?string $pluralModelLabel = 'لاگ پیامک‌های بانکی';
    protected static ?string $modelLabel = 'لاگ پیامک';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([
            'super_admin',
            User::ROLE_SUPERVISOR,
            User::ROLE_SALES,
            User::ROLE_PARTNER,
        ]) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('sender')->label('سرشماره')->badge(),
                TextColumn::make('account_number')->label('شماره حساب')->searchable(),
                TextColumn::make('direction')
                    ->label('جهت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'credit' => 'واریز (+)',
                        'debit' => 'برداشت (-)',
                        default => 'نامشخص',
                    })
                    ->color(fn ($state) => match ($state) {
                        'credit' => 'success',
                        'debit' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('amount_toman')
                    ->label('مبلغ')
                    ->formatStateUsing(fn ($state) => $state !== null ? JalaliHelper::formatToman((int) $state) : '—'),
                TextColumn::make('balance_toman')
                    ->label('مانده')
                    ->formatStateUsing(fn ($state) => $state !== null ? JalaliHelper::formatToman((int) $state) : '—'),
                TextColumn::make('sms_jalali_datetime')->label('زمان پیامک'),
                TextColumn::make('transaction_id')
                    ->label('تراکنش')
                    ->formatStateUsing(fn ($state) => $state ? "#{$state}" : '—'),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => BankSmsLog::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        BankSmsLog::STATUS_PROCESSED, BankSmsLog::STATUS_MERGED => 'success',
                        BankSmsLog::STATUS_DELETED => 'danger',
                        default => 'warning',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label('وضعیت')->options(BankSmsLog::statusLabels()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankSmsLogs::route('/'),
        ];
    }
}
