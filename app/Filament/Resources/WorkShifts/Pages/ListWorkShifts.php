<?php

namespace App\Filament\Resources\WorkShifts\Pages;

use App\Filament\Resources\WorkShifts\WorkShiftResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Artisan;

class ListWorkShifts extends ListRecords
{
    protected static string $resource = WorkShiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateSchedule')
                ->label('تولید خودکار شیفت چرخشی')
                ->icon('heroicon-o-sparkles')
                ->color('info')
                ->schema([
                    TextInput::make('days')->label('تعداد روز')->numeric()->default(30)->required(),
                    Select::make('start_index')
                        ->label('نفر شروع‌کننده از امروز')
                        ->options([
                            0 => 'مهرداد (روز اول)',
                            1 => 'کسرا (روز دوم)',
                            2 => 'یوسف (روز سوم)',
                        ])
                        ->default(0)
                        ->required(),
                ])
                ->action(function (array $data) {
                    Artisan::call('farm:generate-shifts', [
                        '--days' => (int) $data['days'],
                        '--start-index' => (int) $data['start_index'],
                    ]);
                    Notification::make()->success()->title('برنامه شیفت‌ها بدون تغییر در روزهای قبلی تولید شد')->send();
                }),
            CreateAction::make(),
        ];
    }
}
