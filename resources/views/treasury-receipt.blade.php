@php
    $isIncome = $receipt->type === 'income';
    $date = $receipt->transaction_date
        ? \Carbon\Carbon::parse($receipt->transaction_date)->format('d/m/Y')
        : '-';
    $order = $receipt->maintenanceRecord;
    $split = collect(\App\Models\Treasury::PAYMENT_SPLIT)
        ->map(fn($label, $field) => ['label' => $label, 'value' => (float) $receipt->{$field}])
        ->filter(fn($row) => $row['value'] > 0);
    $cell = 'padding: 6px; border: 1px solid #d6e6f3;';
@endphp
<div style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 14px; padding: 20px;" dir="rtl">

    <!-- Header -->
    <div style="display:flex; align-items:center; border-bottom:2px solid #1B2A6B; padding-bottom:10px; margin-bottom:16px;">
        <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:90px; height:auto; margin-left:25px;">
        <div style="flex:1;">
            <h2 style="margin:0; color:#1B2A6B;">شركة أقساط لبيع السيارات</h2>
            <p style="margin:0;">مركز الصيانة فرع جنزور</p>
        </div>
        <div style="text-align:left; font-size:13px; line-height:1.7;">
            <div>رقم الإيصال: <strong>{{ $receipt->id }}</strong></div>
            <div>الرقم اليدوي: <strong>{{ $receipt->manual_receipt_no ?: '-' }}</strong></div>
            <div>التاريخ: <strong>{{ $date }}</strong></div>
        </div>
    </div>

    <!-- Title -->
    <div style="text-align:center; background:#eef6fc; color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 8px; font-weight: bold; font-size: 18px;">
        {{ $isIncome ? 'إيصال قبض' : 'إيصال صرف' }}
    </div>

    <table style="width: 100%; border-collapse: collapse; margin-top: 12px;">
        <tr>
            <td style="{{ $cell }} width: 28%; background:#f7fafd;"><strong>{{ $isIncome ? 'استلمنا من' : 'صُرف إلى' }}:</strong></td>
            <td style="{{ $cell }}">{{ $order?->car?->customer?->name ?? ($receipt->account->name ?? '-') }}</td>
        </tr>
        <tr>
            <td style="{{ $cell }} background:#f7fafd;"><strong>الحساب:</strong></td>
            <td style="{{ $cell }}">{{ $receipt->account->name ?? '-' }}</td>
        </tr>
        @if($order)
            <tr>
                <td style="{{ $cell }} background:#f7fafd;"><strong>أمر الصيانة:</strong></td>
                <td style="{{ $cell }}">
                    <strong>#{{ $order->id }}</strong> —
                    {{ $order->car?->make }} {{ $order->car?->model }} — لوحة {{ $order->car?->license_plate }}
                </td>
            </tr>
        @endif
        <tr>
            <td style="{{ $cell }} background:#f7fafd;"><strong>المبلغ:</strong></td>
            <td style="{{ $cell }} font-size: 16px;"><strong>{{ number_format($receipt->amount, 2) }} د.ل</strong></td>
        </tr>
        @if(filled($receipt->reference))
            <tr>
                <td style="{{ $cell }} background:#f7fafd;"><strong>المرجع:</strong></td>
                <td style="{{ $cell }}">{{ $receipt->reference }}</td>
            </tr>
        @endif
        @if(filled($receipt->note))
            <tr>
                <td style="{{ $cell }} background:#f7fafd;"><strong>البيان:</strong></td>
                <td style="{{ $cell }}">{{ $receipt->note }}</td>
            </tr>
        @endif
    </table>

    <!-- Payment split -->
    <div style="margin-top: 14px; font-weight: bold; color:#1B2A6B;">طريقة الدفع</div>
    <table style="width: 100%; border-collapse: collapse; margin-top: 6px; text-align: center;">
        <tr style="background:#f4f9fd;">
            @foreach($split as $row)
                <th style="{{ $cell }}">{{ $row['label'] }}</th>
            @endforeach
            <th style="{{ $cell }}">الإجمالي</th>
        </tr>
        <tr>
            @foreach($split as $row)
                <td style="{{ $cell }}">{{ number_format($row['value'], 2) }}</td>
            @endforeach
            <td style="{{ $cell }}"><strong>{{ number_format($receipt->amount, 2) }}</strong></td>
        </tr>
    </table>

    <!-- Signatures -->
    <div style="display: flex; justify-content: space-between; margin-top: 45px;">
        <div style="text-align: center;">
            {{ $isIncome ? 'المستلم (أمين الخزينة)' : 'المستلم' }}:
            <br><br>____________________
        </div>
        <div style="text-align: center;">
            {{ $isIncome ? 'الدافع' : 'أمين الخزينة' }}:
            <br><br>____________________
        </div>
    </div>

    <!-- Footer -->
    <div style="border-top: 1px solid #ccc; padding-top: 10px; font-size: 12px; text-align: center; margin-top: 35px; color: #1B2A6B; line-height: 1.7;">
        <div>www.aqssat.ly — الهـواتف: 0918043777 / 0928043777</div>
        <div style="color: #888;">طُبع في {{ now()->format('Y-m-d H:i') }}@if(($receipt->print_count ?? 0) > 1) — نسخة رقم {{ $receipt->print_count }}@endif</div>
    </div>
</div>
