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

    /** أرقام وإحصائيات أوامر الزبون أعلى صفحته */
    protected function getHeaderWidgets(): array
    {
        return [\App\Filament\Resources\CustomerResource\Widgets\CustomerOrderStats::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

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

            // إجمالي المدفوعات والمتبقي انتقلا إلى بطاقات الأرقام أعلى الصفحة (CustomerOrderStats)

            // زر "إضافة إيصال" أزيل من سجل الزبون: الإيصال يُضاف من داخل أمر الصيانة (فيرتبط به) أو من شاشة الإيصالات

            Actions\DeleteAction::make(),
        ];
    }
}
