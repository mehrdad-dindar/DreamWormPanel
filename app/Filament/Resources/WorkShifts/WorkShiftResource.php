<?php

namespace App\Filament\Resources\WorkShifts;

use App\Filament\Resources\WorkShifts\Pages\CreateWorkShift;
use App\Filament\Resources\WorkShifts\Pages\EditWorkShift;
use App\Filament\Resources\WorkShifts\Pages\ListWorkShifts;
use App\Models\WorkShift;
use App\Support\JalaliHelper;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class WorkShiftResource extends Resource
{
    protected static ?string $model = WorkShift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;
    protected static string|UnitEnum|null $navigationGroup = 'برنامه‌ریزی و تیم';
    protected static ?int $navigationSort = 2;
    protected static ?string $navigationLabel = 'برنامه شیفت ماهانه';
    protected static ?string $pluralModelLabel = 'برنامه شیفت‌ها';
    protected static ?string $modelLabel = 'شیفت';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            DatePicker::make('shift_date')
                ->label('تاریخ شیفت')
                ->jalali()
                ->default(JalaliHelper::today())
                ->required(),
            Select::make('user_id')
                ->label('عضو تیم / کارآموز')
                ->relationship('user', 'name')
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('planned_hours')
                ->label('ساعت برنامه‌ریزی‌شده')
                ->numeric()
                ->step(0.5)
                ->default(5.0)
                ->required(),
            Select::make('shift_type')
                ->label('نوع شیفت')
                ->options(WorkShift::typeLabels())
                ->default(WorkShift::TYPE_REGULAR)
                ->native(false)
                ->required(),
            Toggle::make('is_primary')
                ->label('مسئول اصلی شیفت')
                ->default(true),
            TextInput::make('notes')
                ->label('توضیحات')
                ->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('shift_date', 'asc')
            ->columns([
                TextColumn::make('shift_date')->label('تاریخ')->jalaliDate('l d F Y')->sortable(),
                TextColumn::make('user.name')
                    ->label('نام همکار')
                    ->formatStateUsing(fn ($state, WorkShift $s) => $s->user?->respectfulName() ?? $state),
                TextColumn::make('shift_type')
                    ->label('نوع شیفت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => WorkShift::typeLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        WorkShift::TYPE_REGULAR => 'success',
                        WorkShift::TYPE_LOGISTICS => 'info',
                        default => 'warning',
                    }),
                TextColumn::make('planned_hours')->label('مدت (ساعت)')->suffix(' ساعت'),
                IconColumn::make('is_primary')->label('مسئول اصلی')->boolean(),
                TextColumn::make('notes')->label('یادداشت')->limit(40),
            ])
            ->filters([
                SelectFilter::make('user')->label('عضو تیم')->relationship('user', 'name'),
                SelectFilter::make('shift_type')->label('نوع شیفت')->options(WorkShift::typeLabels()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkShifts::route('/'),
            'create' => CreateWorkShift::route('/create'),
            'edit' => EditWorkShift::route('/{record}/edit'),
        ];
    }
}
