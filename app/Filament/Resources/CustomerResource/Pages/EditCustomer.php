<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    /** أزرار ذكية أعلى صفحة الزبون: أعداد وإجماليات تنقلك مباشرة للقوائم المفلترة */
    protected function getHeaderActions(): array
    {
        $customer = $this->getRecord();
        $ordersCount = $customer->maintenanceRecords()->count();
        $receipts = $customer->receiptsQuery()->effective();
        $receiptsCount = (clone $receipts)->count();
        $paidTotal = (clone $receipts)->sum('amount');

        return [
            Actions\Action::make('orders')
                ->label('أوامر الصيانة')
                ->badge($ordersCount)
                ->icon('heroicon-o-wrench-screwdriver')
                ->color('gray')
                ->outlined()
                ->url(MaintenanceRecordResource::getUrl('index', [
                    'tableFilters' => ['customer' => ['customer_id' => $customer->id]],
                ])),

            Actions\Action::make('receipts')
                ->label('الإيصالات')
                ->badge($receiptsCount)
                ->icon('heroicon-o-receipt-percent')
                ->color('gray')
                ->outlined()
                ->url(IncomeReceiptResource::getUrl('index', [
                    'tableFilters' => ['customer' => ['customer_id' => $customer->id]],
                ])),

            Actions\Action::make('paid_total')
                ->label('إجمالي المدفوعات: ' . number_format((float) $paidTotal, 2) . ' د.ل')
                ->icon('heroicon-o-banknotes')
                ->color('gray')
                ->outlined()
                ->disabled(),

            Actions\Action::make('add_receipt')
                ->label('إضافة إيصال')
                ->icon('heroicon-o-plus')
                ->color('success')
                ->visible(fn() => auth()->user()?->can('create_treasury'))
                ->url(IncomeReceiptResource::getUrl('create', ['customer_id' => $customer->id])),

            Actions\DeleteAction::make(),
        ];
    }
}
