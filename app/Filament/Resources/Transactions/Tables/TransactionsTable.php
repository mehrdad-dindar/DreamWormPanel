<?php

namespace App\Filament\Resources\Transactions\Tables;

use App\Models\Transaction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Fieldset;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use pxlrbt\FilamentExcel\Actions\ExportBulkAction;
use pxlrbt\FilamentExcel\Columns\Column;
use pxlrbt\FilamentExcel\Exports\ExcelExport;
use ToneGabes\Filament\Icons\Enums\Phosphor;

class TransactionsTable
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
                    ->defaultImageUrl(fn ($record): string => 'https://ui-avatars.com/api/?name=' . urlencode($record->user->name) . '&color=FFFFFF&background=09090b')
                    ->disk('avatar'),
                TextColumn::make('user.name')
                    ->translateLabel()
                    ->formatStateUsing(fn ($state, $record) => $record->user?->respectfulName() ?? $state)
                    ->sortable(),
                TextColumn::make('type')
                    ->translateLabel()
                    ->formatStateUsing(fn ($state) => Transaction::typeLabel($state))
                    ->color(fn ($record) => match ($record->type) {
                        Transaction::TYPE_INCOME => 'success',
                        Transaction::TYPE_CAPITAL_INJECTION => 'info',
                        Transaction::TYPE_PARTNER_WITHDRAWAL => 'warning',
                        Transaction::TYPE_DEBT_REPAYMENT => 'gray',
                        Transaction::TYPE_PASS_THROUGH => 'primary',
                        default => 'danger',
                    })
                    ->badge(),
                TextColumn::make('amount')
                    ->translateLabel()
                    ->numeric(locale: 'en')
                    ->suffix(' تومان')
                    ->sortable(),
                TextColumn::make('category')
                    ->translateLabel()
                    ->badge()
                    ->searchable(),
                TextColumn::make('ai_status')
                    ->label('وضعیت AI')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        Transaction::AI_STATUS_PENDING => '⏳ در انتظار AI',
                        Transaction::AI_STATUS_FAILED => '⚠️ نیازمند بررسی',
                        default => '✅ تکمیل‌شده',
                    })
                    ->color(fn ($state) => match ($state) {
                        Transaction::AI_STATUS_PENDING => 'warning',
                        Transaction::AI_STATUS_FAILED => 'danger',
                        default => 'success',
                    })
                    ->toggleable(),
                TextColumn::make('transaction_date')
                    ->label('تاریخ تراکنش')
                    ->jalaliDate('d F Y')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->translateLabel()
                    ->jalaliDateTime('d F Y - H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('user')
                    ->translateLabel()
                    ->relationship('user', 'name'),
                SelectFilter::make('type')
                    ->translateLabel()
                    ->options(Transaction::typeLabels()),
                SelectFilter::make('ai_status')
                    ->label('وضعیت AI')
                    ->options([
                        Transaction::AI_STATUS_PENDING => 'در انتظار AI',
                        Transaction::AI_STATUS_COMPLETED => 'تکمیل‌شده',
                        Transaction::AI_STATUS_FAILED => 'نیازمند بررسی',
                    ]),
                SelectFilter::make('category')
                    ->multiple()
                    ->preload()
                    ->options(function () {
                        return array_filter(Transaction::distinct()
                            ->orderBy('category')
                            ->pluck('category', 'category')
                            ->toArray());
                    })
                    ->query(function ($query, $state) {
                        if (! $state['values']) {
                            return $query;
                        }

                        return $query->whereIn('category', $state['values']);
                    })
                    ->translateLabel(),
                Filter::make('created_at')
                    ->schema([
                        Fieldset::make('created_at')
                            ->label(__('Date'))
                            ->schema([
                                DatePicker::make('created_from')->label(__('from date'))->jalali(),
                                DatePicker::make('created_until')->label(__('until date'))->jalali(),
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['created_from'], fn (Builder $q, $date): Builder => $q->whereDate('created_at', '>=', $date))
                            ->when($data['created_until'], fn (Builder $q, $date): Builder => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ExportBulkAction::make()
                        ->label(__('Export Report'))
                        ->exports([
                            ExcelExport::make('table')->withFilename(fn ($resource) => verta()->format('Y_m_d_H_i_s_') . 'transactions')
                                ->withColumns([
                                    Column::make('user.name')->heading(__('User')),
                                    Column::make('type')->heading(__('Type'))->formatStateUsing(fn ($state) => Transaction::typeLabel($state)),
                                    Column::make('amount')->heading(__('Amount'))->formatStateUsing(fn ($state) => number_format($state) . ' تومان'),
                                    Column::make('category')->heading(__('Category')),
                                    Column::make('created_at')->heading(__('Date'))->formatStateUsing(fn ($state) => verta($state)->format('Y/m/d - H:i')),
                                    Column::make('description')->heading(__('Description')),
                                ]),
                        ])
                        ->icon(Phosphor::ExportDuotone),
                ]),
            ]);
    }
}
