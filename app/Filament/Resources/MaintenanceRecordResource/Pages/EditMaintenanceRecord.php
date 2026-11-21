<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Pages;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\Treasury;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMaintenanceRecord extends EditRecord
{
    protected static string $resource = MaintenanceRecordResource::class;

    /** أزرار ذكية: الزبون، إيصالات هذا الأمر ومجموعها، وإضافة دفعة */
    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $customer = $record->car?->customer;
        $receipts = Treasury::query()->where('maintenance_record_id', $record->id)->where('type', 'income')->effective();
        $count = (clone $receipts)->count();
        $paid = (float) (clone $receipts)->sum('amount');

        return [
            Actions\Action::make('go_customer')
                ->label($customer ? 'الزبون: ' . $customer->name : 'الزبون')
                ->icon('heroicon-o-user')
                ->color('gray')
                ->outlined()
                ->visible(fn() => $customer && auth()->user()?->can('view_any_customer'))
                ->url(fn() => CustomerResource::getUrl('edit', ['record' => $customer])),

            Actions\Action::make('receipts')
                ->label('الإيصالات (' . number_format($paid, 2) . ' د.ل)')
                ->badge($count)
                ->icon('heroicon-o-receipt-percent')
                ->color('gray')
                ->outlined()
                ->visible(fn() => auth()->user()?->can('view_any_treasury'))
                ->url(IncomeReceiptResource::getUrl('index', [
                    'tableFilters' => ['maintenance_record' => ['maintenance_record_id' => $record->id]],
                ])),

            Actions\Action::make('add_payment')
                ->label('إضافة دفعة')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn() => auth()->user()?->can('create_treasury'))
                ->url(IncomeReceiptResource::getUrl('create', ['maintenance_record_id' => $record->id])),
        ];
    }
}
