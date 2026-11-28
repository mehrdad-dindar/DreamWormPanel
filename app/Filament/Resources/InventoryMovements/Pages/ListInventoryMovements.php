<?php

namespace App\Filament\Resources\InventoryMovements\Pages;

use App\Filament\Resources\InventoryMovements\InventoryMovementResource;
use App\Models\InventoryMovement;
use App\Support\JalaliHelper;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListInventoryMovements extends ListRecords
{
    protected static string $resource = InventoryMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('setPhysicalBranStock')
                ->label('ثبت موجودی واقعی انبار سبوس')
                ->icon('heroicon-o-scale')
                ->color('warning')
                ->schema([
                    TextInput::make('actual_kg')
                        ->label('موجودی شمارش‌شده فعلی سبوس (کیلوگرم)')
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $targetKg = round(max(0, (float) $data['actual_kg']), 2);
                    $currentLogged = round(InventoryMovement::currentStockKg(InventoryMovement::ITEM_BRAN), 2);
                    $delta = round($targetKg - $currentLogged, 2);

                    InventoryMovement::create([
                        'item' => InventoryMovement::ITEM_BRAN,
                        'movement_type' => InventoryMovement::TYPE_ADJUSTMENT,
                        'quantity_kg' => abs($delta),
                        'signed_quantity_kg' => $delta,
                        'reference_type' => 'manual_audit',
                        'user_id' => auth()->id(),
                        'movement_date' => JalaliHelper::today()->toDateString(),
                        'notes' => "انبارگردانی پنل به {$targetKg} کیلوگرم",
                    ]);

                    Notification::make()->success()->title("موجودی واقعی سبوس روی {$targetKg} کیلوگرم تنظیم شد")->send();
                }),
            CreateAction::make(),
        ];
    }
}
