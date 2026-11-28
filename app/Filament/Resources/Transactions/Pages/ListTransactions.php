<?php

namespace App\Filament\Resources\Transactions\Pages;

use App\Filament\Resources\Transactions\TransactionResource;
use App\Filament\Resources\Transactions\Widgets\MonthlyExpenseChart;
use App\Filament\Resources\Transactions\Widgets\MonthlyIncomeChart;
use App\Models\Transaction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListTransactions extends ListRecords
{
    protected static string $resource = TransactionResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('همه تراکنش‌ها'),
            'operational' => Tab::make('عملیاتی (سود و زیان)')
                ->modifyQueryUsing(fn ($query) => $query->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])),
            'capital' => Tab::make('آورده و برداشت شرکا')
                ->modifyQueryUsing(fn ($query) => $query->whereIn('type', [Transaction::TYPE_CAPITAL_INJECTION, Transaction::TYPE_PARTNER_WITHDRAWAL])),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getHeaderWidgets(): array
    {
        return [
            MonthlyIncomeChart::class,
            MonthlyExpenseChart::class,
        ];
    }
}
