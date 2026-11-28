<?php

namespace App\Filament\Resources\Users\Tables;

use App\Policies\UserPolicy;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                SpatieMediaLibraryImageColumn::make('user.avatar_url')
                    ->label(' ')
                    ->width(40)
                    ->circular()
                    ->collection('avatars')
                    ->defaultImageUrl(fn ($record): string => 'https://ui-avatars.com/api/?name=' . urlencode($record->name) . '&color=FFFFFF&background=09090b')
                    ->disk('avatar'),
                TextColumn::make('name')
                    ->translateLabel()
                    ->description(fn ($record) => $record->persian_name)
                    ->searchable(),
                TextColumn::make('phone')
                    ->translateLabel()
                    ->searchable(),
                TextColumn::make('telegram_id')
                    ->label('تلگرام')
                    ->toggleable(),
                TextColumn::make('bale_id')
                    ->label('بله')
                    ->toggleable(),
                TextColumn::make('roles.name')
                    ->translateLabel()
                    ->formatStateUsing(fn ($state) => __('role.' . $state))
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'super_admin' => Color::Fuchsia,
                        'supervisor' => Color::Rose,
                        'sales' => Color::Emerald,
                        'team' => Color::Sky,
                        'partner' => Color::Purple,
                        'customer' => Color::Lime,
                        default => Color::Amber,
                    })
                    ->searchable(),
                TextColumn::make('created_at')
                    ->translateLabel()
                    ->jalaliDateTime('d F Y - H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->recordActions([
                Action::make('Call')
                    ->visible(fn ($record) => filled($record->phone) && UserPolicy::class)
                    ->authorize('call')
                    ->button()
                    ->color(Color::Fuchsia)
                    ->icon('heroicon-s-phone')
                    ->url(fn ($record) => 'tel:+98' . (int) $record->phone)
                    ->translateLabel(),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
