<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Pages;

use App\Filament\Resources\MaintenanceRecordResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMaintenanceRecords extends ListRecords
{
    protected static string $resource = MaintenanceRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Actions\ExportTableAction::make(),

            // احتساب / إعادة احتساب أتعاب واستحقاق الفنيين لكل الأوامر المفتوحة (غير المقفلة)
            Actions\Action::make('recompute_all_accruals')
                ->label('احتساب استحقاق الفنيين (المفتوحة)')
                ->icon('heroicon-o-calculator')
                ->color('gray')
                ->visible(fn() => auth()->user()?->can('update_maintenance::record'))
                ->requiresConfirmation()
                ->modalHeading('احتساب استحقاق الفنيين لكل الأوامر المفتوحة')
                ->modalDescription('تُعاد أتعاب الفني واستحقاقه لكل أمر لم يُقفل بعد (بالنسبة الحالية)، ويُثبَّت الاستحقاق بتاريخ أمر القبض الذي غطّى نصيب الفني. الأوامر المقفلة لا تتغير.')
                ->action(function () {
                    $count = 0;
                    $accrued = 0;
                    \App\Models\MaintenanceRecord::query()->open()->tracked()->whereNotNull('mechanic_id')
                        ->chunkById(100, function ($orders) use (&$count, &$accrued) {
                            foreach ($orders as $o) {
                                $count++;
                                if ($o->recomputeMechanicAccrual()) {
                                    $accrued++;
                                }
                            }
                        });
                    \Filament\Notifications\Notification::make()
                        ->title("اكتمل الاحتساب: {$count} أمر مفتوح، استحق الفني في {$accrued} منها")
                        ->success()->send();
                }),
            Actions\CreateAction::make(),
        ];
    }
}
