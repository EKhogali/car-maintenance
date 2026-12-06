{{-- فاتورة الزبون: جداول بحدود فقط (بلا تعبئات ملونة لتوفير الحبر)، وفيها كل أوامر القبض الخاصة بالأمر --}}
@php
    use App\Support\Fmt;

    $cell = 'padding: 5px 7px; border: 1px solid #555;';
    $head = $cell . ' font-weight: bold; text-align: center;';
    $ctr = $cell . ' text-align: center;';
    $label = $cell . ' font-weight: bold; width: 22%;';

    $serviceTotal = (float) $record->services->sum('price');
    $partsTotal = (float) $record->partUsages->sum(fn($u) => $u->unit_price * $u->quantity);
    $discount = (float) ($record->discount ?? 0);
    $net = round($serviceTotal + $partsTotal - $discount, 3);

    // أوامر القبض غير الملغاة المرتبطة بالأمر، بتواريخها وقيمها وتوزيع الدفع
    $receipts = $record->receipts()->where('type', 'income')->effective()->orderBy('transaction_date')->orderBy('id')->get();
    $receiptsPaid = (float) $receipts->sum('amount');
    $advance = (float) ($record->advance_payment ?? 0);
    $remaining = round($net - $advance - $receiptsPaid, 3);
@endphp
<style>bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
<div style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 13px; padding: 14px 18px;" dir="rtl">

    <div style="display:flex; align-items:center; border-bottom:2px solid #000; padding-bottom:8px; margin-bottom:10px;">
        <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:80px; height:auto; margin-left:20px;">
        <div>
            <div style="font-size: 20px; font-weight: bold;">شركة أقساط لبيع السيارات</div>
            <div>مركز الصيانة فرع جنزور</div>
        </div>
    </div>

    <div style="text-align:center; font-weight: bold; font-size: 18px; margin: 6px 0 10px;">
        <span style="border: 1.5px solid #000; padding: 3px 26px; display:inline-block;">فاتورة صيانة</span>
    </div>

    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="{{ $label }}">رقم أمر الصيانة:</td>
            <td style="{{ $cell }}"><strong><bdi>{{ $record->id }}</bdi></strong></td>
            <td style="{{ $label }}">تاريخ الخدمة:</td>
            <td style="{{ $cell }}"><bdi>{{ Fmt::date($record->service_date) }}</bdi></td>
        </tr>
        <tr>
            <td style="{{ $label }}">الزبون:</td>
            <td style="{{ $cell }}">{{ $record->car->customer->name ?? '-' }}</td>
            <td style="{{ $label }}">الفني:</td>
            <td style="{{ $cell }}">{{ $record->mechanic->name ?? '-' }}</td>
        </tr>
        <tr>
            <td style="{{ $label }}">السيارة:</td>
            <td style="{{ $cell }}" colspan="3">
                {{ $record->car->make }} - {{ $record->car->model }} @if ($record->car->vin) - <bdi>{{ $record->car->vin }}</bdi> @endif
                — اللوحة: <bdi>{{ $record->car->license_plate }}</bdi>
                — العداد: <bdi>{{ $record->odometer_reading }}</bdi>
            </td>
        </tr>
    </table>

    <div style="font-weight: bold; margin: 10px 0 3px;">الخدمات المقدمة</div>
    <table style="width: 100%; border-collapse: collapse;">
        <thead><tr><th style="{{ $head }}">الخدمة</th></tr></thead>
        <tbody>
            @forelse ($record->services as $service)
                <tr><td style="{{ $cell }}">{{ $service->serviceType->name ?? '-' }}</td></tr>
            @empty
                <tr><td style="{{ $cell }} text-align:center;">لا توجد خدمات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div style="font-weight: bold; margin: 10px 0 3px;">القطع المستخدمة</div>
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr>
                <th style="{{ $head }}">القطعة</th>
                <th style="{{ $head }}">الكمية</th>
                <th style="{{ $head }}">سعر الوحدة</th>
                <th style="{{ $head }}">الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($record->partUsages as $usage)
                <tr>
                    <td style="{{ $cell }}">{{ $usage->part->name ?? '-' }}</td>
                    <td style="{{ $ctr }}"><bdi>{{ (float) $usage->quantity + 0 }}</bdi></td>
                    <td style="{{ $ctr }}"><bdi>{{ Fmt::money($usage->unit_price) }}</bdi></td>
                    <td style="{{ $ctr }}"><bdi>{{ Fmt::money($usage->unit_price * $usage->quantity) }}</bdi></td>
                </tr>
            @empty
                <tr><td style="{{ $cell }} text-align:center;" colspan="4">لا توجد قطع</td></tr>
            @endforelse
        </tbody>
    </table>

    <div style="font-weight: bold; margin: 10px 0 3px;">أوامر القبض (الدفعات)</div>
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr>
                <th style="{{ $head }}">الرقم</th>
                <th style="{{ $head }}">التاريخ</th>
                <th style="{{ $head }}">نقدي</th>
                <th style="{{ $head }}">حوالة</th>
                <th style="{{ $head }}">بطاقة</th>
                <th style="{{ $head }}">صك</th>
                <th style="{{ $head }}">القيمة</th>
            </tr>
        </thead>
        <tbody>
            @if ($advance > 0)
                <tr>
                    <td style="{{ $ctr }}">دفعة مقدمة</td>
                    <td style="{{ $ctr }}"><bdi>{{ Fmt::date($record->service_date) }}</bdi></td>
                    <td style="{{ $ctr }}" colspan="4">-</td>
                    <td style="{{ $ctr }}"><bdi>{{ Fmt::money($advance) }}</bdi></td>
                </tr>
            @endif
            @forelse ($receipts as $r)
                <tr>
                    <td style="{{ $ctr }}"><bdi>{{ $r->display_no }}</bdi></td>
                    <td style="{{ $ctr }}"><bdi>{{ Fmt::date($r->transaction_date) }}</bdi></td>
                    @foreach (['cash_amount', 'transfer_amount', 'card_amount', 'cheque_amount'] as $f)
                        <td style="{{ $ctr }}"><bdi>{{ (float) $r->{$f} > 0 ? Fmt::money($r->{$f}) : '-' }}</bdi></td>
                    @endforeach
                    <td style="{{ $ctr }}"><strong><bdi>{{ Fmt::money($r->amount) }}</bdi></strong></td>
                </tr>
            @empty
                @if ($advance <= 0)
                    <tr><td style="{{ $cell }} text-align:center;" colspan="7">لا توجد دفعات</td></tr>
                @endif
            @endforelse
        </tbody>
    </table>

    <table style="width: 62%; border-collapse: collapse; margin: 12px 0 0 auto;">
        <tr><td style="{{ $label }} width: 55%;">إجمالي الخدمات</td><td style="{{ $cell }}"><bdi>{{ Fmt::money($serviceTotal) }}</bdi> د.ل</td></tr>
        <tr><td style="{{ $label }}">إجمالي قطع الغيار</td><td style="{{ $cell }}"><bdi>{{ Fmt::money($partsTotal) }}</bdi> د.ل</td></tr>
        <tr><td style="{{ $label }}">الخصم</td><td style="{{ $cell }}"><bdi>{{ Fmt::money($discount) }}</bdi> د.ل</td></tr>
        <tr><td style="{{ $label }}">الإجمالي بعد الخصم</td><td style="{{ $cell }}"><strong><bdi>{{ Fmt::money($net) }}</bdi> د.ل</strong></td></tr>
        <tr><td style="{{ $label }}">إجمالي المدفوع</td><td style="{{ $cell }}"><bdi>{{ Fmt::money($receiptsPaid + $advance) }}</bdi> د.ل</td></tr>
        <tr><td style="{{ $label }} border-width: 2px;">المتبقي على الزبون</td><td style="{{ $cell }} border-width: 2px; font-size: 15px;"><strong><bdi>{{ Fmt::money($remaining) }}</bdi> د.ل</strong></td></tr>
    </table>

    @include('partials.print-footer')
</div>
