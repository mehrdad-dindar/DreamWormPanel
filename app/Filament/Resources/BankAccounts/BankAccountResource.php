<?php

namespace App\Filament\Resources\BankAccounts;

use App\Filament\Resources\BankAccounts\Pages\CreateBankAccount;
use App\Filament\Resources\BankAccounts\Pages\EditBankAccount;
use App\Filament\Resources\BankAccounts\Pages\ListBankAccounts;
use App\Models\BankAccount;
use App\Models\User;
use App\Support\JalaliHelper;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BankAccountResource extends Resource
{
    protected static ?string $model = BankAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;
    protected static string|UnitEnum|null $navigationGroup = 'گزارش‌های مالی و تحلیلی';
    protected static ?int $navigationSort = 3;
    protected static ?string $navigationLabel = 'حساب‌های بانکی (پیامک)';
    protected static ?string $pluralModelLabel = 'حساب‌های بانکی';
    protected static ?string $modelLabel = 'حساب بانکی';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([
            'super_admin',
            User::ROLE_SUPERVISOR,
            User::ROLE_SALES,
            User::ROLE_PARTNER,
        ]) ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')
                ->label('عنوان حساب')
                ->placeholder('مثلاً حساب اصلی کارگاه - مهر ایران')
                ->required()
                ->maxLength(255),
            TextInput::make('bank_name')
                ->label('نام بانک')
                ->default('بانک قرض‌الحسنه مهر ایران')
                ->required()
                ->maxLength(255),
            TextInput::make('sender_name')
                ->label('سرشماره پیامک بانک')
                ->default((string) config('services.bank_sms.default_sender', 'B.QMEHRIRAN'))
                ->required()
                ->maxLength(64),
            TextInput::make('account_number')
                ->label('شماره حساب (متغیر)')
                ->unique(ignoreRecord: true)
                ->required()
                ->maxLength(64),
            Select::make('currency_unit')
                ->label('واحد پول داخل پیامک بانک')
                ->options([
                    BankAccount::CURRENCY_RIAL => 'ریال (تبدیل خودکار ÷ ۱۰ به تومان)',
                    BankAccount::CURRENCY_TOMAN => 'تومان (بدون تبدیل)',
                ])
                ->default(BankAccount::CURRENCY_RIAL)
                ->native(false)
                ->required(),
            Select::make('default_user_id')
                ->label('ثبت پیش‌فرض تراکنش‌ها به نام')
                ->relationship('defaultUser', 'name')
                ->searchable()
                ->preload(),
            Toggle::make('is_active')
                ->label('حساب فعال است')
                ->default(true),
            TextInput::make('notes')
                ->label('توضیحات')
                ->maxLength(255)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('عنوان')->searchable(),
                TextColumn::make('sender_name')->label('سرشماره')->badge(),
                TextColumn::make('account_number')->label('شماره حساب')->copyable()->searchable(),
                TextColumn::make('currency_unit')
                    ->label('واحد پیامک')
                    ->formatStateUsing(fn ($state) => $state === BankAccount::CURRENCY_RIAL ? 'ریال → تومان' : 'تومان'),
                TextColumn::make('last_balance_toman')
                    ->label('آخرین مانده')
                    ->formatStateUsing(fn ($state) => $state !== null ? JalaliHelper::formatToman((int) $state) : '—'),
                TextColumn::make('last_sms_at')
                    ->label('آخرین پیامک')
                    ->jalaliDateTime('Y/m/d H:i')
                    ->placeholder('—'),
                IconColumn::make('is_active')->label('فعال')->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankAccounts::route('/'),
            'create' => CreateBankAccount::route('/create'),
            'edit' => EditBankAccount::route('/{record}/edit'),
        ];
    }
}
