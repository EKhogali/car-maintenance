<style>bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
<div style="font-family: Arial, sans-serif; direction: rtl; margin: 40px; color: #000; font-size: 14px;">

    <!-- Header -->
    <div style="display: flex; align-items: center; border-bottom: 2px solid #1B2A6B; padding-bottom: 10px; margin-bottom: 20px;">
        <img src="{{ asset('images/logo-cropped.png') }}" alt="Aqssat Logo" style="width: 60px; height: auto; margin-left: 20px;">
        <div>
            <h2 style="margin: 0; color: #1B2A6B;">شركة أقساط لبيع السيارات</h2>
            <p style="margin: 0;">مركز الصيانة فرع جنزور</p>
        </div>
    </div>

    <!-- Car Info Title -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold;">استمارة فحص السيارة</div>

    <!-- Car Details Table -->
    <table style="width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 12px;">
        @if(!empty($record))
        <tr>
            <td style="padding: 4px; border: 1px solid #1B2A6B; width: 25%;"><strong>رقم أمر الصيانة:</strong></td>
            <td style="padding: 4px; border: 1px solid #1B2A6B;"><strong>{{ $record->id }}</strong></td>
        </tr>
        @endif
        <tr>
            <td style="padding: 4px; border: 1px solid #1B2A6B; width: 25%;"><strong>اسم الزبون:</strong></td>
            <td style="padding: 4px; border: 1px solid #1B2A6B;">{{ $car->customer->name }}</td>
        </tr>
        <tr>
            <td style="padding: 4px; border: 1px solid #1B2A6B;"><strong>رقم الهاتف:</strong></td>
            <td style="padding: 4px; border: 1px solid #1B2A6B;">{{ $car->customer->phone ?? '-' }}</td>
        </tr>
        <tr>
            <td style="padding: 4px; border: 1px solid #1B2A6B;"><strong>رقم لوحة السيارة:</strong></td>
            <td style="padding: 4px; border: 1px solid #1B2A6B;">{{ $car->license_plate }}</td>
        </tr>
        <tr>
            <td style="padding: 4px; border: 1px solid #1B2A6B;"><strong>موديل السيارة:</strong></td>
            <td style="padding: 4px; border: 1px solid #1B2A6B;">{{ $car->model }}</td>
        </tr>
        <tr>
            <td style="padding: 4px; border: 1px solid #1B2A6B;"><strong>لون السيارة:</strong></td>
            <td style="padding: 4px; border: 1px solid #1B2A6B;">{{ $car->color }}</td>
        </tr>
        <tr>
            <td style="padding: 4px; border: 1px solid #1B2A6B;"><strong>العداد:</strong></td>
            <td style="padding: 4px; border: 1px solid #1B2A6B;">{{ $car->mileage }} كم</td>
        </tr>
    </table>

    <!-- Car Image Section -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold; margin-top: 10px;">صور السيارة عند الاستلام</div>
    <div style="display: block; margin-top: 10px;">
        <img src="{{ asset('storage/car_sample.jpg') }}" style="width: 100%; max-width: 290px; height: auto; display: block;">
    </div>

    <!-- Initial Check -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold; margin-top: 10px;">الفحص الأولي</div>
    <div style="border: 1px solid #1B2A6B; height: 80px; margin-top: 10px;"></div>

    <!-- Other Notes -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold; margin-top: 10px;">ملاحظات أخرى</div>
    <div style="border: 1px solid #1B2A6B; height: 100px; margin-top: 10px;"></div>

    <!-- Spare Parts -->
    <div style=" color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 4px 6px; font-weight: bold; margin-top: 10px;"><strong>قطع الغيار</strong></div>
    <div style="border: 1px solid #1B2A6B; height: 100px; margin-top: 5px;"></div>

    <!-- Signatures -->
    <div style="display: flex; justify-content: space-between; margin-top: 20px;">
        <div style="text-align: center;">
            توقيع الموظف:
            <br><br>____________________
        </div>
        <div style="text-align: center;">
            توقيع الزبون:
            <br><br>____________________
        </div>
    </div>

    <div style="text-align:center; font-size:12px; color:#555; margin-top:16px;">طبع بواسطة: {{ auth()->user()?->name }} — {{ now()->format(\App\Support\Fmt::DATETIME) }}</div>

</div>
