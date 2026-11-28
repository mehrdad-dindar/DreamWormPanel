<?php

namespace App\Filament\Resources\InventoryMovements\Pages;

use App\Filament\Resources\InventoryMovements\InventoryMovementResource;
use App\Models\InventoryMovement;
use Filament\Resources\Pages\CreateRecord;

class CreateInventoryMovement extends CreateRecord
{
    protected static string $resource = InventoryMovementResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $qty = abs((float) $data['quantity_kg']);
        $data['signed_quantity_kg'] = $data['movement_type'] === InventoryMovement::TYPE_OUT ? -$qty : $qty;
        $data['user_id'] = auth()->id();
        $data['reference_type'] = 'manual';

        return $data;
    }
}
