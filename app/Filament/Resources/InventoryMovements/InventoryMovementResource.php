<?php

namespace App\Filament\Resources\InventoryMovements;

use App\Filament\Resources\InventoryMovements\Pages\CreateInventoryMovement;
use App\Filament\Resources\InventoryMovements\Pages\EditInventoryMovement;
use App\Filament\Resources\InventoryMovements\Pages\ListInventoryMovements;
use App\Models\InventoryMovement;
use App\Support\JalaliHelper;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class InventoryMovementResource extends Resource
{
    protected static ?string $model = InventoryMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;
    protected static string|UnitEnum|null $navigationGroup = 'مدیریت تولید و گله';
    protected static ?int $navigationSort = 4;
    protected static ?string $navigationLabel = 'انبار سبوس و خوراک';
    protected static ?string $pluralModelLabel = 'گردش انبار';
    protected static ?string $modelLabel = 'تراکنش انبار';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('item')
                ->label('قلم انبار')
                ->options([
                    InventoryMovement::ITEM_BRAN => 'سبوس گندم',
                    InventoryMovement::ITEM_CARROT => 'هویج / خوراک تر',
                ])
                ->default(InventoryMovement::ITEM_BRAN)
                ->native(false)
                ->required(),
            Select::make('movement_type')
                ->label('نوع گردش')
                ->options([
                    InventoryMovement::TYPE_IN => 'ورود به انبار (+)',
                    InventoryMovement::TYPE_OUT => 'خروج / مصرف (-)',
                    InventoryMovement::TYPE_ADJUSTMENT => 'تعدیل انبارگردانی',
                ])
                ->default(InventoryMovement::TYPE_IN)
                ->native(false)
                ->required(),
            TextInput::make('quantity_kg')
                ->label('مقدار (کیلوگرم)')
                ->numeric()
                ->minValue(0)
                ->step(0.5)
                ->required(),
            DatePicker::make('movement_date')
                ->label('تاریخ')
                ->jalali()
                ->default(JalaliHelper::today())
                ->required(),
            TextInput::make('notes')
                ->label('توضیحات')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('movement_date', 'desc')
            ->columns([
                TextColumn::make('movement_date')->label('تاریخ')->jalaliDate('Y/m/d')->sortable(),
                TextColumn::make('item')->label('قلم')->badge(),
                TextColumn::make('movement_type')
                    ->label('نوع')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        InventoryMovement::TYPE_IN => 'ورود',
                        InventoryMovement::TYPE_OUT => 'مصرف',
                        default => 'تعدیل',
                    })
                    ->color(fn ($state) => match ($state) {
                        InventoryMovement::TYPE_IN => 'success',
                        InventoryMovement::TYPE_OUT => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('signed_quantity_kg')->label('تغییر خالص (kg)')->sortable(),
                TextColumn::make('notes')->label('توضیحات')->limit(45),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryMovements::route('/'),
            'create' => CreateInventoryMovement::route('/create'),
            'edit' => EditInventoryMovement::route('/{record}/edit'),
        ];
    }
}
