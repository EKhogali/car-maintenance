<?php

namespace App\Filament\Resources\TreasuryResource\Pages\Concerns;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\MaintenanceRecordResource;
use Filament\Actions;

/** أزرار الانتقال من الإيصال إلى أمر الصيانة والزبون */
trait HasReceiptNavigation
{
    protected function receiptNavigationActions(): array
    {
        $order = $this->getRecord()->maintenanceRecord;
        $customer = $order?->car?->customer;

        return [
            Actions\Action::make('go_order')
                ->label($order ? 'أمر الصيانة #' . $order->id : 'أمر الصيانة')
                ->icon('heroicon-o-wrench-screwdriver')
                ->color('gray')
                ->outlined()
                ->visible(fn() => $order && auth()->user()?->can('view_any_maintenance::record'))
                ->url(fn() => MaintenanceRecordResource::getUrl('edit', ['record' => $order])),

            Actions\Action::make('go_customer')
                ->label($customer ? 'الزبون: ' . $customer->name : 'الزبون')
                ->icon('heroicon-o-user')
                ->color('gray')
                ->outlined()
                ->visible(fn() => $customer && auth()->user()?->can('view_any_customer'))
                ->url(fn() => CustomerResource::getUrl('edit', ['record' => $customer])),
        ];
    }
}
