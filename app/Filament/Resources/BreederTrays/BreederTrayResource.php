<?php

namespace App\Filament\Resources\BreederTrays;

use App\Filament\Resources\BreederTrays\Pages\EditBreederTray;
use App\Filament\Resources\BreederTrays\Pages\ListBreederTrays;
use App\Models\BreederTray;
use App\Support\JalaliHelper;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class BreederTrayResource extends Resource
{
    protected static ?string $model = BreederTray::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;
    protected static string|UnitEnum|null $navigationGroup = 'مدیریت تولید و گله';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'توری‌های مولد (۱ تا ۵۰)';
    protected static ?string $pluralModelLabel = 'توری‌های مولد';
    protected static ?string $modelLabel = 'توری مولد';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('tray_number')
                ->label('شماره لیبل توری (۱ تا ۵۰)')
                ->numeric()
                ->minValue(1)
                ->maxValue(50)
                ->disabledOn('edit')
                ->required(),
            Select::make('status')
                ->label('وضعیت توری')
                ->options(BreederTray::statusLabels())
                ->native(false)
                ->required(),
            TextInput::make('egg_harvest_count')
                ->label('تعداد تخم‌ریزی انجام‌شده (۰ تا ۱۱)')
                ->numeric()
                ->minValue(0)
                ->maxValue(11)
                ->required(),
            Select::make('grams_per_tray')
                ->label('تراکم سوسک داخل توری')
                ->options([
                    0 => '۰ گرم (خالی)',
                    300 => '۳۰۰ گرم (سیکل ۱ تا ۸)',
                    400 => '۴۰۰ گرم (سیکل ۹ تا ۱۱)',
                ])
                ->native(false)
                ->required(),
            DatePicker::make('stocked_at')
                ->label('تاریخ شارژ سوسک جوان')
                ->jalali(),
            DatePicker::make('last_egg_harvest_at')
                ->label('آخرین تخم‌گیری')
                ->jalali(),
            DatePicker::make('next_egg_harvest_at')
                ->label('تخم‌گیری بعدی (۵ روزه)')
                ->jalali(),
            Select::make('source_pupa_batch_id')
                ->label('بچ شفیره مبدا')
                ->relationship('sourcePupaBatch', 'batch_number')
                ->searchable()
                ->nullable(),
            Textarea::make('notes')
                ->label('یادداشت')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tray_number', 'asc')
            ->paginated([25, 50])
            ->columns([
                TextColumn::make('tray_number')
                    ->label('شماره توری')
                    ->formatStateUsing(fn ($state) => 'توری #' . JalaliHelper::toPersianDigits($state))
                    ->sortable(),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => BreederTray::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        BreederTray::STATUS_ACTIVE => 'success',
                        BreederTray::STATUS_SORTING => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('egg_harvest_count')
                    ->label('سیکل تخم‌ریزی')
                    ->formatStateUsing(fn ($state, BreederTray $record) => $record->status === BreederTray::STATUS_EMPTY
                        ? '—'
                        : JalaliHelper::toPersianDigits($state) . ' از ۱۱')
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        $state >= 11 => 'danger',
                        $state >= 8 => 'warning',
                        $state >= 1 => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('grams_per_tray')
                    ->label('تراکم')
                    ->formatStateUsing(fn ($state) => $state > 0 ? JalaliHelper::toPersianDigits($state) . ' گرم' : 'خالی'),
                TextColumn::make('next_egg_harvest_at')
                    ->label('تخم‌گیری بعدی')
                    ->jalaliDate('Y/m/d')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('stocked_at')
                    ->label('تاریخ ورود نسل')
                    ->jalaliDate('Y/m/d')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('وضعیت')
                    ->options(BreederTray::statusLabels()),
            ])
            ->recordActions([
                Action::make('harvestEgg')
                    ->label('ثبت تخم‌گیری')
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->visible(fn (BreederTray $record) => $record->status !== BreederTray::STATUS_EMPTY && $record->egg_harvest_count < 11)
                    ->requiresConfirmation()
                    ->action(function (BreederTray $record) {
                        $today = JalaliHelper::today();
                        $interval = (int) config('farm.breeding.egg_harvest_interval_days', 5);
                        $newCount = $record->egg_harvest_count + 1;
                        $record->update([
                            'egg_harvest_count' => $newCount,
                            'status' => $newCount === 8 ? BreederTray::STATUS_SORTING : BreederTray::STATUS_ACTIVE,
                            'last_egg_harvest_at' => $today->toDateString(),
                            'next_egg_harvest_at' => $newCount >= 11 ? null : $today->copy()->addDays($interval)->toDateString(),
                        ]);
                        Notification::make()->success()->title("تخم‌گیری توری #{$record->tray_number} (سیکل {$newCount}) ثبت شد")->send();
                    }),
                Action::make('makeEmpty')
                    ->label('خالی کردن')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (BreederTray $record) => $record->status !== BreederTray::STATUS_EMPTY)
                    ->requiresConfirmation()
                    ->action(function (BreederTray $record) {
                        $record->update([
                            'status' => BreederTray::STATUS_EMPTY,
                            'egg_harvest_count' => 0,
                            'grams_per_tray' => 0,
                            'stocked_at' => null,
                            'last_egg_harvest_at' => null,
                            'next_egg_harvest_at' => null,
                            'source_pupa_batch_id' => null,
                        ]);
                        Notification::make()->warning()->title("توری #{$record->tray_number} خالی شد")->send();
                    }),
                EditAction::make(),
            ]);
    }

    public static function canCreate(): bool
    {
        return false; // Fixed 50 physical trays 1..50
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBreederTrays::route('/'),
            'edit' => EditBreederTray::route('/{record}/edit'),
        ];
    }
}
