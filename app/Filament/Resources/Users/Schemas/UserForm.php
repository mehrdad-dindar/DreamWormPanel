<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                SpatieMediaLibraryFileUpload::make('avatar_url')
                    ->imageEditorMode(2)
                    ->imageEditor()
                    ->circleCropper()
                    ->collection('avatars')
                    ->image()
                    ->avatar(),
                TextInput::make('name')
                    ->translateLabel()
                    ->required()
                    ->maxLength(255),
                TextInput::make('persian_name')
                    ->label('نام محترمانه فارسی (برای ربات)')
                    ->maxLength(255),
                TextInput::make('phone')
                    ->translateLabel()
                    ->tel()
                    ->reactive()
                    ->live()
                    ->nullable()
                    ->maxLength(255),
                TextInput::make('email')
                    ->translateLabel()
                    ->email()
                    ->live()
                    ->reactive()
                    ->required(fn (Get $get) => is_null($get('phone')) && is_null($get('telegram_id')) && is_null($get('bale_id')))
                    ->maxLength(255),
                TextInput::make('password')
                    ->translateLabel()
                    ->password()
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->maxLength(255),
                Section::make('هویت پیام‌رسان‌ها و دسترسی')
                    ->columns(2)
                    ->schema([
                        TextInput::make('telegram_id')
                            ->label('شناسه عددی تلگرام (Telegram ID)')
                            ->numeric()
                            ->unique(ignoreRecord: true),
                        TextInput::make('telegram_username')
                            ->label('نام کاربری تلگرام')
                            ->maxLength(255),
                        TextInput::make('bale_id')
                            ->label('شناسه عددی بله (Bale ID)')
                            ->numeric()
                            ->unique(ignoreRecord: true),
                        TextInput::make('bale_username')
                            ->label('نام کاربری بله')
                            ->maxLength(255),
                        Select::make('roles')
                            ->translateLabel()
                            ->relationship('roles', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->columnSpanFull(),
                    ]),
                DateTimePicker::make('email_verified_at')
                    ->hiddenOn('create'),
            ]);
    }
}
