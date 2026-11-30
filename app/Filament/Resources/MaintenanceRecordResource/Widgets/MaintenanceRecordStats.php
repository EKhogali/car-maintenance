<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Widgets;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Models\MaintenanceRecord;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/**
 * بطاقات أعلى أمر العمل: قيمة العمل، المدفوع، المتبقي على الزبون، عدد الخدمات والقطع،
 * إيصالات القبض وإيصالات الصرف الخاصة بالأمر (الضغط عليها يفتح قائمة الإيصالات مفلترة على هذا الأمر).
 * المتبقي = إجمالي أمر العمل − إجمالي إيصالات القبض الخاصة به.
 */
class MaintenanceRecordStats extends StatsOverviewWidget
{
    public ?Model $record = null;

    protected static ?string $pollingInterval = null;

    protected int | string | array $columnSpan = 'full';

    /** تتحدث البطاقات بعد إضافة/تعديل/إلغاء قطعة من تبويب القطع دون إعادة تحميل الصفحة */
    protected $listeners = ['refreshOrderStats' => '$refresh'];

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        /** @var MaintenanceRecord $order */
        $order = $this->record;
        if (! $order) {
            return [];
        }

        $base = Treasury::query()->where('maintenance_record_id', $order->id)->effective();
        $income = (clone $base)->where('type', 'income');
        $expense = (clone $base)->where('type', 'expense');
        $incomeCount = (clone $income)->count();
        $paid = round((float) (clone $income)->sum('amount'), 3);
        $expenseCount = (clone $expense)->count();
        $expenseTotal = round((float) (clone $expense)->sum('amount'), 3);
        $remaining = $order->remainingAmount();
        $canSeeReceipts = (bool) auth()->user()?->can('view_any_treasury');
        $filter = ['tableFilters' => ['maintenance_record' => ['maintenance_record_id' => $order->id]]];

        $incomeStat = Stat::make('إيصالات القبض', $incomeCount)
            ->description('اضغط لعرض إيصالات القبض الخاصة بالأمر')
            ->descriptionIcon('heroicon-m-arrow-down-tray')
            ->color('info');
        $expenseStat = Stat::make('إيصالات الصرف', $expenseCount)
            ->description('اضغط لعرض إيصالات الصرف الخاصة بالأمر')
            ->descriptionIcon('heroicon-m-arrow-up-tray')
            ->color('warning');
        if ($canSeeReceipts) {
            $incomeStat->url(IncomeReceiptResource::getUrl('index', $filter));
            $expenseStat->url(ExpenseReceiptResource::getUrl('index', $filter));
        }

        return [
            Stat::make('قيمة العمل', Fmt::money($order->due) . ' د.ل')
                ->description('إجمالي أمر العمل بعد الخصم')
                ->color('primary'),
            Stat::make('إجمالي المدفوع', Fmt::money($paid) . ' د.ل')
                ->description('مجموع إيصالات القبض غير الملغاة')
                ->color('success'),
            Stat::make('المتبقي على الزبون', $order->isLegacy() ? 'مسدد' : Fmt::money($remaining) . ' د.ل')
                ->description($order->isLegacy() ? 'أمر من قبل تشغيل النظام' : 'قيمة العمل − إيصالات القبض')
                ->color($remaining > 0 ? 'danger' : 'success'),
            Stat::make('إجمالي المصروفات', Fmt::money($expenseTotal) . ' د.ل')
                ->description('مجموع إيصالات الصرف الخاصة بالأمر')
                ->color('gray'),
            Stat::make('عدد الخدمات', $order->serviceTypes()->count())->color('gray'),
            Stat::make('عدد قطع الغيار', (float) $order->partUsages()->sum('quantity') + 0)
                ->description($order->partUsages()->count() . ' سطر')
                ->color('gray'),
            $incomeStat,
            $expenseStat,
        ];
    }
}
