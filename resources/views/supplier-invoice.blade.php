<style>bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
{{-- فاتورة المورد من داخل أمر الصيانة: قطع هذا المورد بسعر التكلفة، وما صُرف له، والمتبقي له. بلا ألوان تعبئة. --}}
@php
    use App\Support\Fmt;
    $cell = 'padding: 6px 8px; border: 1px solid #555;';
    $head = $cell . ' font-weight: bold; border-bottom: 2px solid #000;';
    $total = $lines->sum(fn($l) => $l->quantity * (float) ($l->cost_price ?? $l->unit_price));
@endphp
<div style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 14px; padding: 20px;" dir="rtl">
    <div style="display:flex; align-items:center; justify-content:space-between;">
        <div>
            <div style="font-size: 20px; font-weight: bold;">شركة أقساط لبيع السيارات</div>
            <div style="font-size: 13px;">ذات مسؤولية محدودة</div>
        </div>
        <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:80px; height:auto;">
    </div>
    <div style="text-align:center; font-weight: bold; margin-top: 4px; padding-bottom: 8px; border-bottom: 2px solid #000;">مركز الصيانة فرع جنزور</div>

    <div style="text-align:center; font-weight: bold; font-size: 18px; margin: 12px 0;">
        <span style="border: 1.5px solid #000; padding: 4px 24px; display: inline-block;">فاتورة مورد</span>
    </div>

    <table style="width: 100%; border-collapse: collapse;">
        <tr><td style="{{ $cell }} width: 25%; font-weight: bold;">المورد:</td><td style="{{ $cell }}">{{ $supplier->name }} @if($supplier->phone) — هاتف <bdi>{{ $supplier->phone }}</bdi> @endif</td></tr>
        <tr><td style="{{ $cell }} font-weight: bold;">أمر الصيانة:</td><td style="{{ $cell }}">رقم <bdi>{{ $order->id }}</bdi> — {{ $order->car?->make }} {{ $order->car?->model }} — لوحة <bdi>{{ $order->car?->license_plate }}</bdi></td></tr>
        <tr><td style="{{ $cell }} font-weight: bold;">الزبون:</td><td style="{{ $cell }}">{{ $order->car?->customer?->name ?? '-' }}</td></tr>
        <tr><td style="{{ $cell }} font-weight: bold;">تاريخ الخدمة:</td><td style="{{ $cell }}"><bdi>{{ Fmt::date($order->service_date) }}</bdi></td></tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; margin-top: 14px; text-align: center;">
        <thead>
            <tr>
                <th style="{{ $head }}">#</th>
                <th style="{{ $head }}">القطعة</th>
                <th style="{{ $head }}">الكمية</th>
                <th style="{{ $head }}">سعر الوحدة (التكلفة)</th>
                <th style="{{ $head }}">الإجمالي</th>
                <th style="{{ $head }}">مدفوع للمورد</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $i => $line)
                @php $price = (float) ($line->cost_price ?? $line->unit_price); @endphp
                <tr>
                    <td style="{{ $cell }}"><bdi>{{ $i + 1 }}</bdi></td>
                    <td style="{{ $cell }}">{{ $line->part?->name ?? $line->part_name ?? '-' }}</td>
                    <td style="{{ $cell }}"><bdi>{{ $line->quantity }}</bdi></td>
                    <td style="{{ $cell }}"><bdi>{{ Fmt::money($price) }}</bdi></td>
                    <td style="{{ $cell }}"><bdi>{{ Fmt::money($price * $line->quantity) }}</bdi></td>
                    <td style="{{ $cell }}">{{ $line->isPaidToSupplier() ? "☑ نعم (إيصال " . ($line->supplierReceipt?->display_no ?? $line->supplier_receipt_id) . ")" : "☐ لا" }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="width: 60%; border-collapse: collapse; margin-top: 14px;">
        <tr><td style="{{ $cell }} font-weight: bold;">إجمالي الفاتورة:</td><td style="{{ $cell }}"><bdi>{{ Fmt::money($total) }}</bdi> د.ل</td></tr>
        <tr><td style="{{ $cell }} font-weight: bold;">المبلغ كتابة:</td><td style="{{ $cell }}">{{ Fmt::tafqeet($total) }}</td></tr>
        <tr><td style="{{ $cell }} font-weight: bold;">المصروف للمورد:</td><td style="{{ $cell }}"><bdi>{{ Fmt::money($paid) }}</bdi> د.ل</td></tr>
        <tr><td style="{{ $cell }} font-weight: bold; border-top: 2px solid #000;">المتبقي للمورد:</td><td style="{{ $cell }} font-weight: bold; border-top: 2px solid #000;"><bdi>{{ Fmt::money($total - $paid) }}</bdi> د.ل</td></tr>
    </table>

    <div style="display: flex; justify-content: space-between; margin-top: 45px;">
        <div style="text-align: center;">أمين الخزينة:<br><br>____________________</div>
        <div style="text-align: center;">المستلم:<br><br>____________________</div>
    </div>

    <div style="border-top: 1px solid #000; padding-top: 8px; font-size: 12px; text-align: center; margin-top: 30px;">
        تاريخ الطباعة: <bdi>{{ now()->format(Fmt::DATETIME) }}</bdi> — طبع بواسطة: {{ auth()->user()?->name }}
    </div>
</div>
