<style>bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
<div style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 13px; padding: 14px 18px;">

<!-- Header -->
<div style="display:flex; align-items:center; border-bottom:2px solid #1B2A6B; padding-bottom:10px; margin-bottom:14px;">
    <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:90px; height:auto; margin-left:25px;">
    <div>
        <h2 style="margin:0; color:#1B2A6B;">شركة أقساط لبيع السيارات</h2>
        <p style="margin:0;">ذات مسؤولية محدودة</p>
        <p style="margin:0;">مركز الصيانة فرع جنزور</p>
    </div>
</div>

@php
    use App\Support\Fmt;

    $cell = 'padding: 5px 7px; border: 1px solid #555;';
    $head = $cell . ' font-weight: bold; text-align: center;';
    $ctr = $cell . ' text-align: center;';
    $lbl = $cell . ' font-weight: bold; width: 18%;';
    $section = 'color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 5px 8px; margin-top: 14px; font-weight: bold;';

    // الإجماليات من الخدمات والقطع
    $servicesTotal = (float) $record->services->sum('price');
    $partsTotal = (float) $record->partUsages->sum(fn ($u) => $u->quantity * $u->unit_price);
    // تقرير داخلي: تكلفة القطع والزيادة عليها (لا تظهر في فاتورة الزبون)
    $partsCost = (float) $record->partUsages->sum(fn ($u) => $u->quantity * ($u->cost_price ?? $u->unit_price));
    $partsMarkup = $partsTotal - $partsCost;

    $discount = (float) ($record->discount ?? 0);
    $mechanicPct = $record->mechanic_pct ?? 0;
    $mechanicAmount = $record->mechanic_amount ?? 0;
    $companyShare = $record->company_amount;
    $totalAfterDiscount = max(0, $servicesTotal - $discount);
    $mechanicName = $record->mechanic->name ?? \App\Models\Mechanic::find($record->mechanic_id)?->name ?? '-';

    // الإيرادات (حسب نموذج المراجع المالي): الخدمات + القطع − الخصم المسموح
    $totalRevenue = round($servicesTotal + $partsTotal, 3);
    $revenueAfterDiscount = round($totalRevenue - $discount, 3);

    // القيم المدفوعة: أوامر القبض غير الملغاة بتواريخها وأرقامها (والدفعة المقدمة القديمة إن وُجدت)
    $advance = (float) ($record->advance_payment ?? 0);
    $receipts = $record->receipts()->where('type', 'income')->effective()->orderBy('transaction_date')->orderBy('id')->get();
    $paidTotal = round($advance + (float) $receipts->sum('amount'), 3);
    $remaining = round($revenueAfterDiscount - $paidTotal, 3);

    // الخدمات مجمّعة حسب تصنيف فئات الخدمة، مع إجمالي كل فئة
    $byCategory = $record->services->groupBy(fn ($s) => $s->serviceType?->category?->name ?? 'بدون تصنيف');
@endphp

<div style="text-align:center; font-weight: bold; font-size: 18px; margin-bottom: 8px;">
    <span style="border: 1.5px solid #000; padding: 3px 26px; display:inline-block;">تقرير مالي عن أمر عمل رقم <bdi>{{ $record->id }}</bdi></span>
</div>

<!-- Maintenance Record Info -->
<table style="width:100%; border-collapse:collapse;">
    <tr>
        <td style="{{ $lbl }}">رقم الصيانة</td>
        <td style="{{ $cell }}"><strong><bdi>{{ $record->id }}</bdi></strong></td>
        <td style="{{ $lbl }}">التاريخ</td>
        <td style="{{ $cell }}"><bdi>{{ Fmt::date($record->service_date) }}</bdi></td>
    </tr>
    <tr>
        <td style="{{ $lbl }}">الزبون</td>
        <td style="{{ $cell }}">{{ $record->car->customer->name ?? '-' }}</td>
        <td style="{{ $lbl }}">رقم اللوحة</td>
        <td style="{{ $cell }}"><bdi>{{ $record->car->license_plate }}</bdi></td>
    </tr>
    <tr>
        <td style="{{ $lbl }}">نوع السيارة</td>
        <td style="{{ $cell }}">{{ $record->car->make }} {{ $record->car->model }} @if ($record->car->vin) – VIN: <bdi>{{ $record->car->vin }}</bdi> @endif</td>
        <td style="{{ $lbl }}">قراءة العداد</td>
        <td style="{{ $cell }}"><bdi>{{ $record->odometer_reading }}</bdi></td>
    </tr>
    <tr>
        <td style="{{ $lbl }}">الفني</td>
        <td style="{{ $cell }}">{{ $mechanicName }}</td>
        <td style="{{ $lbl }}">نسبة الفني</td>
        <td style="{{ $cell }}"><bdi>{{ $record->mechanic_pct }}%</bdi></td>
    </tr>
</table>

<!-- الخدمات المقدمة: حسب تصنيف فئات الخدمة مع إجمالي كل فئة -->
<div style="{{ $section }}">الخدمات المقدمة</div>
<table style="width: 100%; border-collapse: collapse; margin-top: 4px;">
    <thead>
        <tr>
            <th style="{{ $head }}">الفئة / الخدمة</th>
            <th style="{{ $head }}" width="22%">القيمة (د.ل)</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($byCategory as $category => $items)
            <tr style="font-weight: bold;">
                <td style="{{ $cell }}">{{ $category }} <span style="font-weight: normal;">(إجمالي الفئة)</span></td>
                <td style="{{ $ctr }}"><bdi>{{ Fmt::money($items->sum('price')) }}</bdi></td>
            </tr>
            @foreach ($items as $svc)
                <tr>
                    <td style="{{ $cell }} padding-right: 22px;">{{ $svc->serviceType->name ?? '-' }}</td>
                    <td style="{{ $ctr }}"><bdi>{{ Fmt::money($svc->price) }}</bdi></td>
                </tr>
            @endforeach
        @empty
            <tr><td style="{{ $cell }} text-align:center;" colspan="2">لا توجد خدمات</td></tr>
        @endforelse
    </tbody>
</table>

<!-- الإيرادات والقيم المدفوعة والمتبقي -->
<div style="{{ $section }}">الإيرادات والمدفوعات</div>
<table style="width: 100%; border-collapse: collapse; margin-top: 4px;">
    <tr><td style="{{ $cell }} font-weight:bold;" colspan="3">إيراد الخدمات</td><td style="{{ $ctr }}" width="22%"><bdi>{{ Fmt::money($servicesTotal) }}</bdi></td></tr>
    <tr><td style="{{ $cell }} font-weight:bold;" colspan="3">إيراد قطع الغيار</td><td style="{{ $ctr }}"><bdi>{{ Fmt::money($partsTotal) }}</bdi></td></tr>
    <tr><td style="{{ $cell }} font-weight:bold;" colspan="3">إجمالي الإيرادات</td><td style="{{ $ctr }}"><strong><bdi>{{ Fmt::money($totalRevenue) }}</bdi></strong></td></tr>
    <tr><td style="{{ $cell }} font-weight:bold;" colspan="3">خصم مسموح به</td><td style="{{ $ctr }}"><bdi>{{ Fmt::money($discount) }}</bdi></td></tr>
    <tr><td style="{{ $cell }} font-weight:bold;" colspan="3">إجمالي الإيراد بعد الخصم</td><td style="{{ $ctr }}"><strong><bdi>{{ Fmt::money($revenueAfterDiscount) }}</bdi></strong></td></tr>

    @if ($advance > 0)
        <tr>
            <td style="{{ $cell }} font-weight:bold;">القيمة المدفوعة</td>
            <td style="{{ $cell }}">دفعة مقدمة</td>
            <td style="{{ $cell }}">تاريخ الدفع <bdi>{{ Fmt::date($record->service_date) }}</bdi></td>
            <td style="{{ $ctr }}"><bdi>{{ Fmt::money($advance) }}</bdi></td>
        </tr>
    @endif
    @foreach ($receipts as $r)
        <tr>
            <td style="{{ $cell }} font-weight:bold;">القيمة المدفوعة</td>
            <td style="{{ $cell }}">إيصال رقم <bdi>{{ $r->display_no }}</bdi></td>
            <td style="{{ $cell }}">تاريخ الدفع <bdi>{{ Fmt::date($r->transaction_date) }}</bdi></td>
            <td style="{{ $ctr }}"><bdi>{{ Fmt::money($r->amount) }}</bdi></td>
        </tr>
    @endforeach
    @if ($receipts->isEmpty() && $advance <= 0)
        <tr><td style="{{ $cell }} text-align:center;" colspan="4">لا توجد دفعات</td></tr>
    @endif
    <tr><td style="{{ $cell }} font-weight:bold;" colspan="3">إجمالي المدفوع</td><td style="{{ $ctr }}"><bdi>{{ Fmt::money($paidTotal) }}</bdi></td></tr>
    <tr style="font-weight: bold;"><td style="{{ $cell }} border-width: 2px;" colspan="3">القيمة المتبقية</td><td style="{{ $ctr }} border-width: 2px;"><bdi>{{ Fmt::money($remaining) }}</bdi></td></tr>
</table>

<!-- الفني وتكلفة القطع -->
<table style="width: 100%; border-collapse: collapse; margin-top: 10px;">
    <tr>
        <td style="{{ $lbl }}">اسم الفني</td>
        <td style="{{ $cell }}">{{ $mechanicName }}</td>
        <td style="{{ $lbl }}">نسبة الفني</td>
        <td style="{{ $ctr }}"><bdi>{{ rtrim(rtrim(number_format((float) $mechanicPct, 2), '0'), '.') }}%</bdi></td>
        <td style="{{ $ctr }}" width="16%"><strong><bdi>{{ Fmt::money($mechanicAmount) }}</bdi></strong></td>
    </tr>
    <tr>
        <td style="{{ $lbl }}" colspan="2">قطع الغيار المستعملة في الصيانة</td>
        <td style="{{ $lbl }}">قيمة التكلفة</td>
        <td style="{{ $ctr }}" colspan="2"><strong><bdi>{{ Fmt::money($partsCost) }}</bdi></strong></td>
    </tr>
</table>

<!-- Totals Summary (التوزيع الداخلي) -->
<div style="{{ $section }}">الإجماليات</div>

<table style="width: 100%; border-collapse: collapse; margin-top: 4px;">
    <thead>
        <tr>
            <th style="{{ $head }}">الجهة</th>
            <th style="{{ $head }}">النسبة</th>
            <th style="{{ $head }}">المبلغ (د.ل)</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td style="{{ $cell }}">إجمالي الخدمات:</td>
            <td style="{{ $ctr }}">/</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($servicesTotal, 3) }}</bdi></td>
        </tr>
        <tr>
            <td style="{{ $cell }}">الخصم المسموح:</td>
            <td style="{{ $ctr }}">/</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($discount, 3) }}</bdi></td>
        </tr>
        <tr>
            <td style="{{ $cell }}">الاجمالي بعد الخصم:</td>
            <td style="{{ $ctr }}">/</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($totalAfterDiscount, 3) }}</bdi></td>
        </tr>
        <tr>
            <td style="{{ $cell }}">الفني ({{ $mechanicName ?? '-' }}) من اجمالي الخدمات (قبل الخصم)</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format((float) $mechanicPct, 2) }}%</bdi></td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($mechanicAmount, 3) }}</bdi></td>
        </tr>
        <tr>
            <td style="{{ $cell }}">اجمالي قطع الغيار:</td>
            <td style="{{ $ctr }}">/</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($partsTotal, 3) }}</bdi></td>
        </tr>
        @if ((float) $record->earned_discount > 0)
        <tr>
            <td style="{{ $cell }}">الخصم المكتسب من المورد{{ $record->earnedDiscountSupplier ? ' (' . $record->earnedDiscountSupplier->name . ')' : '' }} — إيراد للشركة:</td>
            <td style="{{ $ctr }}">/</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format((float) $record->earned_discount, 3) }}</bdi></td>
        </tr>
        @endif
        <tr>
            <td style="{{ $cell }}">منها تكلفة شراء القطع (داخلي):</td>
            <td style="{{ $ctr }}">/</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($partsCost, 3) }}</bdi></td>
        </tr>
        <tr>
            <td style="{{ $cell }}">منها الزيادة على القطع:</td>
            <td style="{{ $ctr }}">/</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($partsMarkup, 3) }}</bdi></td>
        </tr>
        {{-- حصة المسؤول الفني (المشرف) مخفية من المطبوعات فقط، وما زالت محسوبة ومحفوظة داخليا في supervisor_amount --}}
        <tr style="font-weight: bold;">
            <td style="{{ $cell }}">حصة الشركة</td>
            <td style="{{ $ctr }}">باقي المبلغ</td>
            <td style="{{ $ctr }}"><bdi>{{ number_format($companyShare, 3) }}</bdi></td>
        </tr>
    </tbody>
</table>

<!-- التوقيع -->
<div style="display: flex; justify-content: flex-end; margin-top: 22px;">
    <div style="text-align: center; min-width: 200px; font-weight: bold; padding-bottom: 36px;">أمين الخزينة</div>
</div>

@include('partials.print-footer')

</div>
