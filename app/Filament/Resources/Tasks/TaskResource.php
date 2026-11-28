<?php

namespace App\Filament\Resources\Tasks;

use App\Filament\Resources\Tasks\Pages\CreateTask;
use App\Filament\Resources\Tasks\Pages\EditTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\Task;
use App\Support\JalaliHelper;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;
    protected static string|UnitEnum|null $navigationGroup = 'برنامه‌ریزی و تیم';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'مدیریت وظایف';
    protected static ?string $pluralModelLabel = 'وظایف تیم';
    protected static ?string $modelLabel = 'وظیفه';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')
                ->label('کد پیگیری')
                ->default(fn () => 'T-' . time())
                ->unique(ignoreRecord: true)
                ->required(),
            Select::make('task_type')
                ->label('نوع کار')
                ->options(Task::typeLabels())
                ->default(Task::TYPE_DAILY)
                ->native(false)
                ->required(),
            Select::make('accountable_id')
                ->label('مسئول / طراح کار')
                ->relationship('accountableUser', 'name')
                ->default(auth()->id())
                ->searchable(),
            Select::make('assignee_id')
                ->label('مجری کار')
                ->relationship('assignee', 'name')
                ->searchable(),
            DatePicker::make('deadline')
                ->label('موعد انجام')
                ->jalali(),
            Select::make('status')
                ->label('وضعیت')
                ->options(Task::statusLabels())
                ->default(Task::STATUS_PENDING)
                ->native(false)
                ->required(),
            Textarea::make('description')
                ->label('شرح وظیفه')
                ->required()
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label('کد')->searchable()->copyable(),
                TextColumn::make('task_type')
                    ->label('نوع')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Task::typeLabels()[$state] ?? $state),
                TextColumn::make('description')->label('شرح')->limit(45)->tooltip(fn ($state) => $state),
                TextColumn::make('accountableUser.name')
                    ->label('مسئول')
                    ->formatStateUsing(fn ($state, Task $t) => $t->accountableUser?->respectfulName() ?? $state),
                TextColumn::make('assignee.name')
                    ->label('مجری')
                    ->formatStateUsing(fn ($state, Task $t) => $t->assignee?->respectfulName() ?? $t->assignee_name ?? '—'),
                TextColumn::make('deadline')->label('موعد')->jalaliDate('Y/m/d')->sortable(),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Task::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        Task::STATUS_COMPLETED => 'success',
                        Task::STATUS_IN_PROGRESS => 'info',
                        Task::STATUS_CANCELLED => 'gray',
                        default => 'warning',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label('وضعیت')->options(Task::statusLabels()),
                SelectFilter::make('task_type')->label('نوع کار')->options(Task::typeLabels()),
            ])
            ->recordActions([
                Action::make('complete')
                    ->label('انجام شد')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (Task $record) => $record->status !== Task::STATUS_COMPLETED)
                    ->action(function (Task $record) {
                        $record->update([
                            'status' => Task::STATUS_COMPLETED,
                            'completed_by' => auth()->id(),
                            'completed_at' => JalaliHelper::now(),
                        ]);
                        Notification::make()->success()->title("وظیفه {$record->code} تکمیل شد")->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Task::open()->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'edit' => EditTask::route('/{record}/edit'),
        ];
    }
}
