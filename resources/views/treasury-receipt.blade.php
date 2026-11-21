@php
    $isIncome = $receipt->type === 'income';
    $date = $receipt->transaction_date
        ? \Carbon\Carbon::parse($receipt->transaction_date)->format('d/m/Y')
        : '-';
@endphp
<div style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 14px; padding: 20px;" dir="rtl">

    <!-- Header -->
    <div style="display:flex; align-items:center; border-bottom:2px solid #3e2f92; padding-bottom:10px; margin-bottom:20px;">
        <img src="{{ asset('storage/logo.jpg') }}" alt="logo" style="width:90px; height:auto; margin-left:25px;">
        <div>
            <h2 style="margin:0; color:#3e2f92;">شركة أقساط لبيع السيارات</h2>
            <p style="margin:0;">مركز الصيانة فرع جنزور</p>
        </div>
    </div>

    <!-- Title -->
    <div style="background:#f6efe2; color:#3e2f92; border-right:4px solid #c9a15d; padding: 6px; font-weight: bold;">
        {{ $isIncome ? 'إيصال قبض' : 'إيصال صرف' }}
    </div>

    <table style="width: 100%; border-collapse: collapse; margin-top: 10px;" border="1">
        <tr>
            <td style="padding: 6px; width: 30%;"><strong>رقم الإيصال الآلي:</strong></td>
            <td style="padding: 6px;"><strong>{{ $receipt->id }}</strong></td>
        </tr>
        <tr>
            <td style="padding: 6px;"><strong>رقم الإيصال اليدوي:</strong></td>
            <td style="padding: 6px;"><strong>{{ $receipt->manual_receipt_no ?: '-' }}</strong></td>
        </tr>
        <tr>
            <td style="padding: 6px;"><strong>التاريخ:</strong></td>
            <td style="padding: 6px;">{{ $date }}</td>
        </tr>
        <tr>
            <td style="padding: 6px;"><strong>الحساب:</strong></td>
            <td style="padding: 6px;">{{ $receipt->account->name ?? '-' }}</td>
        </tr>
        <tr>
            <td style="padding: 6px;"><strong>النوع:</strong></td>
            <td style="padding: 6px;">{{ $isIncome ? 'إيراد' : 'مصروف' }}</td>
        </tr>
        <tr style="background:#faf5ea;">
            <td style="padding: 6px;"><strong>المبلغ:</strong></td>
            <td style="padding: 6px;"><strong>{{ number_format($receipt->amount, 2) }} د.ل</strong></td>
        </tr>
        @if(filled($receipt->reference))
            <tr>
                <td style="padding: 6px;"><strong>المرجع:</strong></td>
                <td style="padding: 6px;">{{ $receipt->reference }}</td>
            </tr>
        @endif
        @if(filled($receipt->note))
            <tr>
                <td style="padding: 6px;"><strong>ملاحظة:</strong></td>
                <td style="padding: 6px;">{{ $receipt->note }}</td>
            </tr>
        @endif
    </table>

    <!-- Signatures -->
    <div style="display: flex; justify-content: space-between; margin-top: 40px;">
        <div style="text-align: center;">
            المستلم:
            <br><br>____________________
        </div>
        <div style="text-align: center;">
            أمين الخزينة:
            <br><br>____________________
        </div>
    </div>

    <!-- Footer -->
    <div style="border-top: 1px solid #ccc; padding-top: 12px; font-size: 13px; text-align: center; margin-top: 40px; color: #3e2f92; line-height: 1.8;">
        <div>الموقع الإلكتروني: www.aqssat.ly</div>
        <div>الهـواتف: 0918043777 / 0928043777</div>
        <div style="color: #888;">{{ now()->format('Y-m-d H:i:s') }}</div>
    </div>
</div>
