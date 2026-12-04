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
 * أوامر القبض وأذونات الصرف الخاصة بالأمر (الضغط عليها يفتح قائمة الإيصالات مفلترة على هذا الأمر).
 * المتبقي = إجمالي أمر العمل − إجمالي أوامر القبض الخاصة به.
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
        $order = $this->record?->fresh();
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
        $accrual = $order->mechanicAccrual;
        $servicesTotal = round((float) $order->services()->sum('price'), 3);
        $partsTotal = round((float) $order->partUsages()->get()->sum(fn($p) => $p->quantity * $p->unit_price), 3);
        $canSeeReceipts = (bool) auth()->user()?->can('view_any_treasury');
        $filter = ['tableFilters' => ['maintenance_record' => ['maintenance_record_id' => $order->id]]];

        $incomeStat = Stat::make('أوامر القبض', $incomeCount)
            ->description('اضغط لعرض أوامر القبض الخاصة بالأمر')
            ->descriptionIcon('heroicon-m-arrow-down-tray')
            ->color('info');
        $expenseStat = Stat::make('أذونات الصرف', $expenseCount)
            ->description('اضغط لعرض أذونات الصرف الخاصة بالأمر')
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
                ->description('مجموع أوامر القبض غير الملغاة')
                ->color('success'),
            // المتبقي دائما رقم (صفر للأوامر القديمة التي لم تُحتسب)
            Stat::make('المتبقي على الزبون', Fmt::money($remaining) . ' د.ل')
                ->description($order->isLegacy() ? 'أمر قديم (قبل تشغيل النظام): لم يُحتسب' : 'قيمة العمل − أوامر القبض')
                ->color($remaining > 0 ? 'danger' : 'success'),
            Stat::make('إجمالي المصروفات', Fmt::money($expenseTotal) . ' د.ل')
                ->description('مجموع أذونات الصرف الخاصة بالأمر')
                ->color('gray'),
            // تفصيل الإجمالي: خدمات − خصم + قطع = قيمة العمل
            Stat::make('إجمالي الخدمات', Fmt::money($servicesTotal) . ' د.ل')
                ->description($order->services()->count() . ' خدمة — قبل الخصم')
                ->color('gray'),
            Stat::make('الخصم', Fmt::money($order->discount) . ' د.ل')
                ->description('الخدمات بعد الخصم: ' . Fmt::money(max(0, $servicesTotal - (float) $order->discount)) . ' د.ل')
                ->color('gray'),
            Stat::make('إجمالي قطع الغيار', Fmt::money($partsTotal) . ' د.ل')
                ->description($order->partUsages()->count() . ' سطر — بسعر الزبون')
                ->color('gray'),
            // استحقاق الفني: لا يستحق أتعابه قبل أن يغطي المحصَّل نصيبه، وتاريخه = تاريخ أمر القبض الذي غطّاه
            Stat::make('استحقاق الفني', $accrual ? Fmt::money($accrual->amount) . ' د.ل' : ($order->mechanic_id ? 'لم يستحق بعد' : 'لا فني'))
                ->description($accrual
                    ? 'بتاريخ ' . Fmt::date($accrual->accrued_on) . ' (نصيبه ' . Fmt::money($order->mechanic_amount) . ' د.ل)'
                    : ($order->mechanic_id ? 'نصيبه ' . Fmt::money($order->mechanic_amount) . ' د.ل ولم يغطّه المحصَّل بعد' : ''))
                ->color($accrual ? 'success' : 'gray'),
            Stat::make('حالة الإقفال', $order->isClosed() ? 'مقفل' : 'مفتوح')
                ->description($order->isClosed() ? 'أُقفل بتاريخ ' . Fmt::date($order->closed_at) : 'يمكن التعديل وإعادة الاحتساب')
                ->color($order->isClosed() ? 'danger' : 'info'),
            Stat::make('الخصم المكتسب من الموردين', Fmt::money($order->earned_discount) . ' د.ل')
                ->description('إيراد للشركة، لا يغيّر قيمة القطع ولا ما يدفعه الزبون')
                ->color('success'),
            $incomeStat,
            $expenseStat,
        ];
    }
}
