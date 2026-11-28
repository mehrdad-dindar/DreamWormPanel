<?php

namespace App\Filament\Resources\DailyReports;

use App\Filament\Resources\DailyReports\Pages\CreateDailyReport;
use App\Filament\Resources\DailyReports\Pages\EditDailyReport;
use App\Filament\Resources\DailyReports\Pages\ListDailyReports;
use App\Models\DailyReport;
use App\Support\JalaliHelper;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DailyReportResource extends Resource
{
    protected static ?string $model = DailyReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;
    protected static string|UnitEnum|null $navigationGroup = 'مدیریت تولید و گله';
    protected static ?int $navigationSort = 3;
    protected static ?string $navigationLabel = 'گزارش‌های روزانه سالن';
    protected static ?string $pluralModelLabel = 'گزارش‌های روزانه';
    protected static ?string $modelLabel = 'گزارش روزانه';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('user_id')
                ->label('ثبت‌کننده')
                ->relationship('user', 'name')
                ->default(auth()->id())
                ->required(),
            DatePicker::make('report_date')
                ->label('تاریخ گزارش')
                ->jalali()
                ->default(JalaliHelper::today())
                ->required(),
            TextInput::make('bran_kg')->label('سبوس مصرفی (کیلوگرم)')->numeric()->default(0),
            TextInput::make('carrot_kg')->label('هویج مصرفی (کیلوگرم)')->numeric()->default(0),
            TextInput::make('carrot_pulp_kg')->label('تفاله هویج (کیلوگرم)')->numeric()->default(0),
            TextInput::make('larvae_harvested_kg')->label('لارو برداشت‌شده (کیلوگرم)')->numeric()->default(0),
            TextInput::make('frass_kg')->label('فراس / کود (کیلوگرم)')->numeric()->default(0),
            TextInput::make('temperature')->label('دمای سالن (°C)')->numeric()->step(0.1),
            TextInput::make('humidity')->label('رطوبت سالن (%)')->numeric()->step(0.1),
            Select::make('mortality_status')
                ->label('وضعیت تلفات')
                ->options([
                    'normal' => 'عادی',
                    'low' => 'کم',
                    'elevated' => 'افزایشی (هشدار)',
                    'critical' => 'بحرانی',
                ])
                ->default('normal')
                ->native(false),
            Textarea::make('notes')->label('توضیحات')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('report_date', 'desc')
            ->columns([
                TextColumn::make('report_date')->label('تاریخ')->jalaliDate('Y/m/d')->sortable(),
                TextColumn::make('user.name')
                    ->label('ثبت‌کننده')
                    ->formatStateUsing(fn ($state, DailyReport $r) => $r->user?->respectfulName() ?? $state),
                TextColumn::make('temperature')->label('دما')->suffix(' °C')->sortable(),
                TextColumn::make('humidity')->label('رطوبت')->suffix(' %')->sortable(),
                TextColumn::make('bran_kg')->label('سبوس (kg)')->sortable(),
                TextColumn::make('carrot_kg')->label('هویج (kg)'),
                TextColumn::make('larvae_harvested_kg')->label('لارو (kg)')->sortable(),
                TextColumn::make('mortality_status')
                    ->label('تلفات')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'critical', 'elevated' => 'danger',
                        default => 'success',
                    }),
                TextColumn::make('platform')->label('منبع')->badge()->toggleable(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDailyReports::route('/'),
            'create' => CreateDailyReport::route('/create'),
            'edit' => EditDailyReport::route('/{record}/edit'),
        ];
    }
}
