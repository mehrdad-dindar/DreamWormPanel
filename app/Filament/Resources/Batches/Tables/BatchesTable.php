<?php

namespace App\Filament\Resources\Batches\Tables;

use App\Models\Batch;
use App\Support\JalaliHelper;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BatchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('batch_number', 'desc')
            ->columns([
                TextColumn::make('batch_number')
                    ->label('شماره بچ')
                    ->formatStateUsing(fn ($state) => "#{$state}")
                    ->sortable()
                    ->searchable(),
                TextColumn::make('stage')
                    ->label('مرحله')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Batch::stageLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        Batch::STAGE_EGG_MICRO => 'info',
                        Batch::STAGE_LARVAE => 'warning',
                        Batch::STAGE_PUPA => 'primary',
                        Batch::STAGE_BEETLE => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Batch::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        Batch::STATUS_ACTIVE => 'success',
                        Batch::STATUS_HARVESTED => 'info',
                        Batch::STATUS_CULLED => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('actual_boxes')
                    ->label('سینی‌ها')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('stage_age')
                    ->label('سن مرحله')
                    ->state(fn (Batch $record) => JalaliHelper::toPersianDigits($record->daysInCurrentStage()) . ' روز'),
                TextColumn::make('stage_started_at')
                    ->label('شروع مرحله')
                    ->jalaliDate('Y/m/d')
                    ->sortable(),
                TextColumn::make('expected_harvest_date')
                    ->label('برداشت احتمالی')
                    ->jalaliDate('Y/m/d')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('harvested_larvae_kg')
                    ->label('لارو (kg)')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('وضعیت')
                    ->default(Batch::STATUS_ACTIVE)
                    ->options(Batch::statusLabels()),
                SelectFilter::make('stage')
                    ->label('مرحله')
                    ->options(Batch::stageLabels()),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
