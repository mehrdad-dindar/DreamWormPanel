<?php

namespace App\Filament\Resources\Transactions\Schemas;

use App\Models\Transaction;
use App\Support\JalaliHelper;
use emmanpbarrameda\FilamentTakePictureField\Forms\Components\TakePicture;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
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
                                    ->translateLabel()
                                    ->inline()
                                    ->default(Transaction::TYPE_EXPENSE)
                                    ->options(Transaction::typeLabels())
                                    ->colors([
                                        Transaction::TYPE_INCOME => 'success',
                                        Transaction::TYPE_EXPENSE => 'danger',
                                        Transaction::TYPE_CAPITAL_INJECTION => 'info',
                                    ])
                                    ->required(),
                                Select::make('category')
                                    ->translateLabel()
                                    ->options(Transaction::categoryOptions())
                                    ->searchable()
                                    ->native(false),
                                DatePicker::make('transaction_date')
                                    ->label('تاریخ تراکنش')
                                    ->jalali()
                                    ->default(JalaliHelper::today())
                                    ->required(),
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
                                    ->shouldDeleteOnEdit(false),
                            ]),
                    ]),
                Select::make('user_id')
                    ->label('ثبت‌کننده / شریک مرتبط')
                    ->relationship('user', 'name')
                    ->default(auth()->id())
                    ->searchable()
                    ->preload()
                    ->disabled(fn () => ! (auth()->user()?->canAssignTasks() ?? false))
                    ->dehydrated()
                    ->required(),
                Hidden::make('source')
                    ->default('panel'),
            ]);
    }
}
