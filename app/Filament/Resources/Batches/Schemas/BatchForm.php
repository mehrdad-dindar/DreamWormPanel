<?php

namespace App\Filament\Resources\Batches\Schemas;

use App\Models\Batch;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use ToneGabes\Filament\Icons\Enums\Phosphor;

class BatchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('اطلاعات اصلی دسته و چرخه زیستی')
                    ->icon(Phosphor::Tray->duotone())
                    ->columns(3)
                    ->schema([
                        TextInput::make('batch_number')
                            ->label('شماره بچ')
                            ->prefixIcon('heroicon-o-tag')
                            ->default(fn () => (Batch::max('batch_number') ?? 0) + 1)
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->numeric(),
                        Select::make('stage')
                            ->label('مرحله زیستی')
                            ->options(Batch::stageLabels())
                            ->default(Batch::STAGE_EGG_MICRO)
                            ->native(false)
                            ->required(),
                        Select::make('status')
                            ->label('وضعیت')
                            ->options(Batch::statusLabels())
                            ->default(Batch::STATUS_ACTIVE)
                            ->native(false)
                            ->required(),
                        TextInput::make('actual_boxes')
                            ->label('تعداد سینی / باکس')
                            ->numeric()
                            ->default(1)
                            ->required(),
                        DatePicker::make('egg_date')
                            ->label('تاریخ شروع / تخم‌گیری')
                            ->hintAction(
                                Action::make('today')
                                    ->icon('heroicon-o-calendar')
                                    ->action(fn (Set $set) => $set('egg_date', Carbon::today()))
                                    ->translateLabel(),
                            )
                            ->live()
                            ->reactive()
                            ->default(today())
                            ->afterStateUpdated(function (Set $set, $state) {
                                $set('stage_started_at', $state);
                                $set('expected_harvest_date', Carbon::parse($state)->addDays(70));
                                $set('watering_dates', Batch::calculateDates('water', $state, 14, 1));
                                $set('feeding_dates', Batch::calculateDates('feed', $state, 22, 2));
                                $set('fertilization_dates', Batch::calculateDates('fertilize', $state, 2, 20));
                            })
                            ->jalali()
                            ->required(),
                        DatePicker::make('stage_started_at')
                            ->label('شروع مرحله فعلی')
                            ->jalali()
                            ->default(today())
                            ->required(),
                        DatePicker::make('expected_harvest_date')
                            ->label('تاریخ برداشت مورد انتظار')
                            ->jalali()
                            ->reactive()
                            ->default(fn (Get $get) => Carbon::parse($get('egg_date') ?? today())->addDays(70)),
                        Select::make('source_batch_id')
                            ->label('بچ مبدا')
                            ->relationship('sourceBatch', 'batch_number')
                            ->searchable()
                            ->nullable(),
                        Select::make('parent_batch_id')
                            ->label('بچ والد (تقسیم تراکم)')
                            ->relationship('parentBatch', 'batch_number')
                            ->searchable()
                            ->nullable(),
                    ]),
                Section::make('ثبت شفیره‌گیری و برداشت تجاری')
                    ->columns(4)
                    ->collapsed()
                    ->schema([
                        TextInput::make('pupa_weight_grams')
                            ->label('وزن شفیره (گرم)')
                            ->numeric()
                            ->suffix('گرم'),
                        Select::make('pupa_quality')
                            ->label('کیفیت شفیره')
                            ->options([
                                Batch::PUPA_QUALITY_HIGH => 'عالی',
                                Batch::PUPA_QUALITY_MEDIUM => 'متوسط',
                                Batch::PUPA_QUALITY_LOW => 'ضعیف',
                            ])
                            ->native(false),
                        TextInput::make('harvested_larvae_kg')
                            ->label('لارو برداشت‌شده (کیلوگرم)')
                            ->numeric()
                            ->step(0.1)
                            ->suffix('کیلو'),
                        TextInput::make('frass_kg')
                            ->label('فراس (کود) برداشت‌شده')
                            ->numeric()
                            ->step(0.1)
                            ->suffix('کیلو'),
                        Textarea::make('notes')
                            ->label('یادداشت')
                            ->columnSpanFull(),
                    ]),
                Section::make('تاریخ‌های عملیات قدیمی (پشتیبان)')
                    ->columns(3)
                    ->collapsed()
                    ->schema([
                        Repeater::make('watering_dates')
                            ->translateLabel()
                            ->default(Batch::calculateDates('water', period: 14, interval: 1))
                            ->reorderable(false)
                            ->deletable(false)
                            ->collapsible()
                            ->collapsed()
                            ->itemLabel(fn ($state) => isset($state['date']) ? verta($state['date'])->format('d F Y') : '')
                            ->schema([
                                DatePicker::make('date')->translateLabel()->jalali()->required(),
                            ]),
                        Repeater::make('feeding_dates')
                            ->translateLabel()
                            ->default(Batch::calculateDates('feed', period: 22, interval: 2))
                            ->reorderable(false)
                            ->deletable(false)
                            ->collapsible()
                            ->collapsed()
                            ->itemLabel(fn ($state) => isset($state['date']) ? verta($state['date'])->format('d F Y') : '')
                            ->schema([
                                DatePicker::make('date')->translateLabel()->jalali()->required(),
                            ]),
                        Repeater::make('fertilization_dates')
                            ->translateLabel()
                            ->default(Batch::calculateDates('fertilize', period: 2, interval: 20))
                            ->reorderable(false)
                            ->deletable(false)
                            ->collapsible()
                            ->collapsed()
                            ->itemLabel(fn ($state) => isset($state['date']) ? verta($state['date'])->format('d F Y') : '')
                            ->schema([
                                DatePicker::make('date')->translateLabel()->jalali()->required(),
                            ]),
                    ]),
            ]);
    }
}
