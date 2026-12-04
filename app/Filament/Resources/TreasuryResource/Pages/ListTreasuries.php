<?php

namespace App\Filament\Resources\TreasuryResource\Pages;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Filament\Resources\TreasuryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListTreasuries extends ListRecords
{
    protected static string $resource = TreasuryResource::class;

    /** رقم أمر الصيانة إن فُتحت القائمة مفلترة عليه (من بطاقات أمر الصيانة) */
    protected function filteredOrderId(): ?int
    {
        $id = data_get($this->tableFilters, 'maintenance_record.maintenance_record_id');

        return filled($id) ? (int) $id : null;
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        // رجوع مباشر إلى أمر الصيانة الذي فُتحت منه القائمة
        if (($orderId = $this->filteredOrderId()) && auth()->user()?->can('view_any_maintenance::record')) {
            $actions[] = Actions\Action::make('back_to_order')
                ->label('الرجوع إلى أمر الصيانة #' . $orderId)
                ->icon('heroicon-o-arrow-right')
                ->color('gray')
                ->url(MaintenanceRecordResource::getUrl('edit', ['record' => $orderId]));
        }

        $actions[] = \App\Filament\Actions\ExportTableAction::make();

        $type = static::getResource()::receiptType();
        $params = ($orderId = $this->filteredOrderId()) ? ['maintenance_record_id' => $orderId] : [];

        // في قائمة كل الحركات: زران منفصلان، بدل زر واحد عام
        if ($type === null) {
            $actions[] = Actions\Action::make('new_income')
                ->label('إضافة أمر قبض')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->visible(fn() => IncomeReceiptResource::canCreate())
                ->url(IncomeReceiptResource::getUrl('create', $params));
            $actions[] = Actions\Action::make('new_expense')
                ->label('إضافة إذن صرف')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->visible(fn() => ExpenseReceiptResource::canCreate())
                ->url(ExpenseReceiptResource::getUrl('create', $params));
        } else {
            $actions[] = Actions\CreateAction::make()
                ->label($type === 'income' ? 'إضافة أمر قبض' : 'إضافة إذن صرف')
                ->url(static::getResource()::getUrl('create', $params));
        }

        return $actions;
    }
}
