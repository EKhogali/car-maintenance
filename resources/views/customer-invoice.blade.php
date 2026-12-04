<style>bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
<div style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 14px; padding: 20px;" dir="rtl">

    <!-- Header -->
    <div style="display:flex; align-items:center; border-bottom:2px solid #1B2A6B; padding-bottom:10px; margin-bottom:20px;">
        <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:90px; height:auto; margin-left:25px;"> {{-- ✅ Maximized --}}
        <div>
            <h2 style="margin:0; color:#1B2A6B;">شركة أقساط لبيع السيارات</h2>
            <p style="margin:0;">مركز الصيانة فرع جنزور</p>
        </div>
    </div>

    <!-- Title -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold;">فاتورة صيانة</div>

    <!-- Customer & Car Info -->
    <table style="width: 100%; border-collapse: collapse; margin-top: 10px;">
        <tr>
            <td style="padding: 5px;"><strong>رقم أمر الصيانة:</strong></td>
            <td style="padding: 5px;"><strong>{{ $record->id }}</strong></td>
        </tr>
        <tr>
            <td style="padding: 5px;"><strong>الزبون:</strong></td>
            <td style="padding: 5px;">{{ $record->car->customer->name }}</td>
        </tr>
        <tr>
            <td style="padding: 5px;"><strong>السيارة:</strong></td>
            <!-- <td style="padding: 5px;">{{ $record->car->make }} - {{ $record->car->model }} -  <br> {{ $record->car->license_plate }}</td> -->
            <td style="padding: 5px;">
                {{ $record->car->make }} - {{ $record->car->model }} - {{ $record->car->vin }}<br>
                رقم اللوحة: <bdi>{{ $record->car->license_plate }}</bdi><br>
                قراءة العداد: <bdi>{{ $record->odometer_reading }}</bdi>
            </td>

        </tr>
        <tr>
            <td style="padding: 5px;"><strong>تاريخ الخدمة:</strong></td>
            <td style="padding: 5px;">{{ \App\Support\Fmt::date($record->service_date) }}</td>
        </tr>
    </table>

    <!-- Services Table -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold; margin-top: 20px;">الخدمات المقدمة
    </div>
    <table style="width: 100%; border-collapse: collapse;" border="1">
        <thead>
            <tr style="">
                <th style="padding: 6px;">الخدمة</th>
                <!-- <th style="padding: 6px;">السعر</th> -->
            </tr>
        </thead>
        <tbody>
            @php $serviceTotal = 0; @endphp

            @foreach ($record->services as $service)
                @php $serviceTotal += $service->price; @endphp
                <tr>
                    <td style="padding: 6px;">{{ $service->serviceType->name ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Parts Table (With Price and Subtotal) -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold; margin-top: 20px;">القطع المستخدمة
    </div>
    <table style="width: 100%; border-collapse: collapse;" border="1">
        <thead>
            <tr style="">
                <th style="padding: 6px; text-align: center; vertical-align: middle;">القطعة</th>
                <th style="padding: 6px; text-align: center; vertical-align: middle;">الكمية</th>
                <th style="padding: 6px; text-align: center; vertical-align: middle;">سعر الوحدة</th>
                <th style="padding: 6px; text-align: center; vertical-align: middle;">الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @php $partsTotal = 0; @endphp
            @foreach ($record->partUsages as $usage)
                @php
                    $subtotal = $usage->unit_price * $usage->quantity;
                    $partsTotal += $subtotal;
                @endphp
                <tr>
                    <td style="padding: 6px; text-align: center; vertical-align: middle;">{{ $usage->part->name }}</td>
                    <td style="padding: 6px; text-align: center; vertical-align: middle;">{{ $usage->quantity }}</td>
                    <td style="padding: 6px; text-align: center; vertical-align: middle;">
                        {{ number_format($usage->unit_price, 3) }}</td>
                    <td style="padding: 6px; text-align: center; vertical-align: middle;">{{ number_format($subtotal, 3) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>


    <!-- Totals -->
    <div style=" padding: 6px; font-weight: bold; margin-top: 20px;">الإجمالي</div>
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 30px;">


        <tr>
            <td style="padding: 5px;"><strong>إجمالي الخدمات:</strong></td>
            <td style="padding: 5px;">{{ number_format($serviceTotal, 3) }} د.ل</td>
        </tr>
        <tr>
            <td style="padding: 5px;"><strong>إجمالي قطع الغيار:</strong></td>
            <td style="padding: 5px;">{{ number_format($partsTotal, 3) }} د.ل</td>
        </tr>
        <tr>
            <td style="padding: 5px;"><strong>المجموع الفرعي:</strong></td>
            <td style="padding: 5px;">{{ number_format($serviceTotal + $partsTotal, 3) }} د.ل</td>
        </tr>
        <tr>
            <td style="padding: 5px;"><strong>الخصم:</strong></td>
            <td style="padding: 5px;">{{ number_format($record->discount, 3) }} د.ل</td>
        </tr>
        <tr>
            <td style="padding: 5px; color:#1B2A6B; font-weight:bold;"><strong>الإجمالي بعد الخصم:</strong></td>
            <td style="padding: 5px; color:#1B2A6B; font-weight:bold;">
                {{ number_format(($serviceTotal + $partsTotal) - $record->discount, 3) }} د.ل</td>
        </tr>
        @if($record->advance_payment > 0)
            <tr>
                <td style="padding: 5px;"><strong>الدفعة المقدمة:</strong></td>
                <td style="padding: 5px;">{{ number_format($record->advance_payment, 3) }} د.ل</td>
            </tr>
        @endif
        @php
            // المدفوع بأوامر القبض المرتبطة بالأمر (غير الملغاة)، ثم المتبقي على الزبون = المستحق − الدفعة المقدمة − الإيصالات
            $receiptsPaid = round($record->paidAmount() - (float) $record->advance_payment, 3);
            $remaining = round(($serviceTotal + $partsTotal) - $record->discount - $record->paidAmount(), 3);
        @endphp
        @if($receiptsPaid > 0)
            <tr>
                <td style="padding: 5px;"><strong>المدفوع بأوامر قبض:</strong></td>
                <td style="padding: 5px;"><bdi>{{ number_format($receiptsPaid, 3) }}</bdi> د.ل</td>
            </tr>
        @endif
        <tr>
            <td style="padding: 5px; font-weight:bold; border-top: 1.5px solid #000;"><strong>المتبقي على الزبون:</strong></td>
            <td style="padding: 5px; font-weight:bold; border-top: 1.5px solid #000;">
                <bdi>{{ number_format($remaining, 3) }}</bdi> د.ل
            </td>
        </tr>


        <tr>
            <td style="padding: 5px;"><strong>الميكانيكي:</strong></td>
            <td style="padding: 5px;">{{ $record->mechanic->name ?? '-' }}</td>
        </tr>
        <!-- <tr>
            <td style="padding: 5px;"><strong>قراءة العداد:</strong></td>
            <td style="padding: 5px;">{{ $record->odometer_reading }} كم</td>
        </tr> -->
    </table>

    <!-- Footer -->
    <div
        style="border-top: 1px solid #ccc; padding-top: 12px; font-size: 13px; text-align: center; margin-top: 40px; color: #1B2A6B; line-height: 1.8;">
        <div>الموقع الإلكتروني: www.aqssat.ly</div>
        <div>البريد الإلكتروني: cars@aqssat.ly</div>
        <div>الهـواتف: 0918043777 / 0928043777</div>
        <div style="color: #888;">{{ now()->format(\App\Support\Fmt::DATETIME) }} — طبع بواسطة: {{ auth()->user()?->name }}</div>
    </div>


</div>