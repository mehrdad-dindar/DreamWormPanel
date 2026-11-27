<?php

namespace App\Filament\Resources\Transactions\Schemas;

use emmanpbarrameda\FilamentTakePictureField\Forms\Components\TakePicture;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

class TransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Grid::make(3)
                    ->components([
                        Section::make('transaction')
                            ->columnSpan(2)
                            ->columns()
                            ->components([
                                TextInput::make('amount')
                                    ->translateLabel()
                                    ->mask(RawJs::make('$money($input)'))
                                    ->suffix('تومان')
                                    ->mutateStateForValidationUsing(fn ($state) => str_replace(',', '', $state))
                                    ->mutateDehydratedStateUsing(fn ($state) => str_replace(',', '', $state))
                                    ->numeric()
                                    ->required(),
                                ToggleButtons::make('type')
                                    ->inline()
                                    ->default(0)
                                    ->boolean(__('income'),__('expense')),
                                TextInput::make('category')
                                    ->translateLabel()
                                    ->maxLength(255),
                                Textarea::make('description')
                                    ->translateLabel()
                                    ->columnSpanFull(),
                            ]),
                        Section::make('attachment')
                            ->columnSpan(1)
                            ->components([
                                TakePicture::make('attachment')
                                    ->label('Camera')
                                    ->disk('public')
                                    ->directory('transactions')
                                    ->visibility('public')
                                    ->showCameraSelector(false)
                                    ->aspect('9:16')
                                    ->imageQuality(80)
                                    ->shouldDeleteOnEdit(false)
                            ]),
                    ]),
                Hidden::make('user_id')
                    ->default(auth()->id()),
            ]);
    }
}
