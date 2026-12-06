<?php

namespace App\Filament\Resources\ActivityLogResource\Pages;

use App\Filament\Actions\ExportTableAction;
use App\Filament\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListActivityLogs extends ListRecords
{
    protected static string $resource = ActivityLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportTableAction::make(),

            // تنظيف الجدول عندما يكبر: حذف كل السجلات الأقدم من تاريخ معين (لمن يملك صلاحية الحذف)
            Actions\Action::make('purge')
                ->label('حذف السجلات الأقدم من تاريخ')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn() => (bool) auth()->user()?->can('delete_any_activity::log'))
                ->modalHeading('حذف السجلات القديمة')
                ->modalDescription('يُحذف نهائيا كل ما سُجِّل قبل التاريخ المختار، ولا يمكن التراجع. يبقى سطر واحد يوثق عملية الحذف.')
                ->form([
                    Forms\Components\DatePicker::make('before')
                        ->label('احذف كل ما قبل هذا التاريخ')
                        ->required()
                        ->maxDate(now()->subDay()),
                ])
                ->action(function (array $data) {
                    $n = ActivityLog::where('created_at', '<', $data['before'])->delete();
                    ActivityLogger::log('delete', 'حذف ' . $n . ' سجلا من سجل النشاط (الأقدم من ' . $data['before'] . ')');
                    Notification::make()->title('حُذف ' . $n . ' سجلا')->success()->send();
                }),
        ];
    }
}
