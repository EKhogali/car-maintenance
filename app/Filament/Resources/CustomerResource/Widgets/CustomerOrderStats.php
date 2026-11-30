<?php

namespace App\Filament\Resources\CustomerResource\Widgets;

use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\Customer;
use App\Support\Fmt;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/**
 * أرقام وإحصائيات أوامر الصيانة الخاصة بالزبون أعلى صفحته:
 * القيمة الكلية لكل أوامره، المدفوع، المتبقي، وعدد الأوامر المكتملة/غير المكتملة والخالصة/غير الخالصة.
 */
class CustomerOrderStats extends StatsOverviewWidget
{
    public ?Model $record = null;

    protected static ?string $pollingInterval = null;

    protected int | string | array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        /** @var Customer $customer */
        $customer = $this->record;
        if (! $customer) {
            return [];
        }

        $s = $customer->orderStats();
        $ordersUrl = fn(array $extra = []) => MaintenanceRecordResource::getUrl('index', [
            'tableFilters' => ['customer' => ['customer_id' => $customer->id]] + $extra,
        ]);

        return [
            Stat::make('إجمالي القيمة المطلوبة من الزبون', Fmt::money($s['total']) . ' د.ل')
                ->description('القيمة الكلية لكل أوامر الصيانة (' . $s['count'] . ' أمر)')
                ->color('primary')
                ->url($ordersUrl()),
            Stat::make('إجمالي المدفوع', Fmt::money($s['paid']) . ' د.ل')
                ->description('إيصالات القبض غير الملغاة')
                ->color('success'),
            Stat::make('المتبقي على الزبون', Fmt::money($s['remaining']) . ' د.ل')
                ->description('الأوامر القديمة قبل تشغيل النظام تُعتبر مسددة')
                ->color($s['remaining'] > 0 ? 'danger' : 'success'),
            Stat::make('عدد أوامر الصيانة', $s['count'])
                ->color('gray')
                ->url($ordersUrl()),
            Stat::make('أوامر مكتملة', $s['completed'])
                ->color('success')
                ->url($ordersUrl(['status' => ['value' => 'completed']])),
            Stat::make('أوامر غير مكتملة', $s['in_progress'])
                ->color('warning')
                ->url($ordersUrl(['status' => ['value' => 'in_progress']])),
            Stat::make('أوامر خالصة', $s['settled'])
                ->description('لا متبقي عليها')
                ->color('success'),
            Stat::make('أوامر غير خالصة', $s['unsettled'])
                ->description('عليها مبلغ متبق')
                ->color($s['unsettled'] > 0 ? 'danger' : 'gray'),
        ];
    }
}
