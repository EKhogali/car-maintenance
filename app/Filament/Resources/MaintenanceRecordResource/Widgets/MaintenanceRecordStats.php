<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Widgets;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Models\MaintenanceRecord;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;

/**
 * بطاقات أعلى أمر العمل (مضغوطة): قيمة العمل، المقبوضات، المتبقي، المصروفات، الخدمات والخصم والقطع، الفني، الإقفال، الخصم المكتسب.
 * أزرار الأوامر (استلام دفعة، صرف للفني، دفعة لمورد...) داخل البطاقات نفسها بدل الأزرار العلوية.
 * المتبقي = قيمة العمل − إجمالي أوامر القبض الخاصة بالأمر.
 */
class MaintenanceRecordStats extends Widget
{
    protected static string $view = 'filament.widgets.order-cards';

    public ?Model $record = null;

    protected int | string | array $columnSpan = 'full';

    /** تتحدث البطاقات بعد إضافة/تعديل/إلغاء قطعة من تبويب القطع دون إعادة تحميل الصفحة */
    protected $listeners = ['refreshOrderStats' => '$refresh'];

    /** @return array<int, array{title:string, value:string, sub:?string, color:string, buttons:array}> */
    public function getCards(): array
    {
        /** @var MaintenanceRecord|null $order */
        $order = $this->record?->fresh();
        if (! $order) {
            return [];
        }

        $user = auth()->user();
        $closed = $order->isClosed();
        $canCreateReceipt = (bool) $user?->can('create_treasury') && ! $closed;
        $canSeeReceipts = (bool) $user?->can('view_any_treasury');

        $base = Treasury::query()->where('maintenance_record_id', $order->id)->effective();
        $incomeCount = (clone $base)->where('type', 'income')->count();
        $paid = round((float) (clone $base)->where('type', 'income')->sum('amount'), 3);
        $expenseCount = (clone $base)->where('type', 'expense')->count();
        $expenseTotal = round((float) (clone $base)->where('type', 'expense')->sum('amount'), 3);
        $remaining = $order->remainingAmount();
        $accrual = $order->mechanicAccrual;
        $servicesTotal = round((float) $order->services()->sum('price'), 3);
        $partsTotal = round((float) $order->partUsages()->get()->sum(fn($p) => $p->quantity * $p->unit_price), 3);
        $filter = ['tableFilters' => ['maintenance_record' => ['maintenance_record_id' => $order->id]]];
        $money = fn($v) => Fmt::money($v) . ' د.ل';

        $incomeButtons = [];
        if ($canCreateReceipt) {
            $incomeButtons[] = ['label' => 'استلام دفعة', 'url' => IncomeReceiptResource::getUrl('create', ['maintenance_record_id' => $order->id]), 'primary' => true];
        }
        if ($canSeeReceipts) {
            $incomeButtons[] = ['label' => 'الأوامر (' . $incomeCount . ')', 'url' => IncomeReceiptResource::getUrl('index', $filter)];
        }

        $expenseButtons = [];
        if ($canCreateReceipt && $order->mechanic_id) {
            $expenseButtons[] = ['label' => 'صرف للفني', 'url' => ExpenseReceiptResource::getUrl('create', ['maintenance_record_id' => $order->id, 'mechanic_id' => $order->mechanic_id]), 'primary' => true];
        }
        if ($canCreateReceipt && $order->partUsages()->whereNotNull('supplier_id')->exists()) {
            $expenseButtons[] = ['label' => 'دفعة لمورد', 'event' => 'paySupplierFromCard', 'primary' => true];
        }
        if ($canSeeReceipts) {
            $expenseButtons[] = ['label' => 'الأذونات (' . $expenseCount . ')', 'url' => ExpenseReceiptResource::getUrl('index', $filter)];
        }

        $discountButtons = [];
        if (! $closed && $user?->can('update_maintenance::record')) {
            $discountButtons[] = ['label' => 'تسجيل خصم مكتسب', 'event' => 'earnedDiscountFromCard', 'primary' => true];
        }

        return [
            ['title' => 'قيمة العمل', 'value' => $money($order->due), 'sub' => 'بعد الخصم المسموح', 'color' => 'primary', 'buttons' => []],
            ['title' => 'إجمالي المقبوضات', 'value' => $money($paid), 'sub' => $incomeCount . ' أمر قبض', 'color' => 'success', 'buttons' => $incomeButtons],
            // المتبقي دائما رقم (صفر للأوامر القديمة التي لم تُحتسب)
            ['title' => 'المتبقي على الزبون', 'value' => $money($remaining), 'sub' => $order->isLegacy() ? 'أمر قديم: لم يُحتسب' : 'قيمة العمل − المقبوضات', 'color' => $remaining > 0 ? 'danger' : 'success', 'buttons' => []],
            ['title' => 'إجمالي المصروفات', 'value' => $money($expenseTotal), 'sub' => $expenseCount . ' إذن صرف', 'color' => 'warning', 'buttons' => $expenseButtons],
            ['title' => 'إجمالي الخدمات', 'value' => $money($servicesTotal), 'sub' => $order->services()->count() . ' خدمة — قبل الخصم', 'color' => 'gray', 'buttons' => []],
            ['title' => 'الخصم المسموح', 'value' => $money($order->discount), 'sub' => 'الخدمات بعد الخصم: ' . $money(max(0, $servicesTotal - (float) $order->discount)), 'color' => 'gray', 'buttons' => []],
            // إيراد الخدمات = إجمالي الخدمات بعد الخصم المسموح. مكسب القطع = مجموع القيمة المضافة على القطع (سعر الزبون − التكلفة) × الكمية
            ['title' => 'إيراد الخدمات', 'value' => $money(max(0, $servicesTotal - (float) $order->discount)), 'sub' => 'إجمالي الخدمات − الخصم المسموح', 'color' => 'success', 'buttons' => []],
            ['title' => 'مكسب قطع الغيار', 'value' => $money($order->partsProfit()), 'sub' => 'مجموع القيمة المضافة على القطع', 'color' => 'success', 'buttons' => []],
            ['title' => 'إجمالي قطع الغيار', 'value' => $money($partsTotal), 'sub' => $order->partUsages()->count() . ' سطر — بسعر الزبون', 'color' => 'gray', 'buttons' => []],
            // أتعاب الفني من إجمالي الخدمات قبل الخصم (الخصم لا يمس حسابه)؛ تاريخ الاستحقاق = تاريخ أمر القبض الذي غطّى نصيبه
            ['title' => 'استحقاق الفني', 'value' => $accrual ? $money($accrual->amount) : ($order->mechanic_id ? 'لم يستحق بعد' : 'لا فني'),
                'sub' => $accrual ? 'بتاريخ ' . Fmt::date($accrual->accrued_on) . ' (نصيبه ' . $money($order->mechanic_amount) . ')' : ($order->mechanic_id ? 'نصيبه ' . $money($order->mechanic_amount) . ' ولم يغطّه المحصَّل بعد' : null),
                'color' => $accrual ? 'success' : 'gray', 'buttons' => []],
            ['title' => 'حالة الإقفال', 'value' => $closed ? 'مقفل' : 'مفتوح', 'sub' => $closed ? 'أُقفل ' . Fmt::date($order->closed_at) . ' — كل مستنداته مجمّدة' : 'يمكن التعديل وإضافة المستندات', 'color' => $closed ? 'danger' : 'info', 'buttons' => []],
            ['title' => 'الخصم المكتسب', 'value' => $money($order->earned_discount), 'sub' => 'إيراد للشركة، لا يغيّر ما يدفعه الزبون', 'color' => 'success', 'buttons' => $discountButtons],
        ];
    }
}
