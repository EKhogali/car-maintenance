{{--
    إيصال القبض / الصرف المطبوع.
    - بلا ألوان تعبئة (حدود فقط) لتوفير الحبر
    - $copies: نسخة أو نسختان في أمر طباعة واحد (كل نسخة في صفحة)
    - تاريخ الطباعة وعدد مرات الطباعة يظهران أسفل كل نسخة
    - الأرقام داخل <bdi class="n"> حتى لا تلتصق بالكتابة العربية ولا ينقلب ترتيبها
--}}
@php
    use App\Support\Fmt;

    $copies = max(1, (int) ($copies ?? 1));
    $printNo = (int) ($receipt->print_count ?? 0) + 1; // رقم هذه الطباعة (يُسجَّل عند الضغط على طباعة)
    $isIncome = $receipt->type === 'income';
    $order = $receipt->maintenanceRecord;
    $customer = $order?->car?->customer;
    $party = $isIncome
        ? ($customer?->name ?? $receipt->account->name ?? '-')
        : ($receipt->supplier?->name ?? $receipt->mechanic?->name ?? $customer?->name ?? $receipt->account->name ?? '-');
    $split = collect(\App\Models\Treasury::PAYMENT_SPLIT)
        ->map(fn($label, $field) => ['label' => $label, 'value' => (float) $receipt->{$field}])
        ->filter(fn($row) => $row['value'] > 0);
    $remaining = ($isIncome && $order) ? $order->remainingAmount() : null;
    $cell = 'padding: 7px 8px; border: 1px solid #555;';
    $label = $cell . ' width: 26%; font-weight: bold;';
@endphp
<style>
    .rcpt .n { unicode-bidi: isolate; direction: ltr; display: inline-block; padding: 0 3px; }
</style>
<div class="rcpt" style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 14px;" dir="rtl">
@for ($copy = 1; $copy <= $copies; $copy++)
    <div style="padding: 20px;">

        <!-- الرأس: اسم الشركة وتحته "ذات مسؤولية محدودة" يمينا، والشعار يسارا -->
        <div style="display:flex; align-items:center; justify-content:space-between;">
            <div style="text-align:right;">
                <div style="font-size: 20px; font-weight: bold;">شركة أقساط لبيع السيارات</div>
                <div style="font-size: 13px;">ذات مسؤولية محدودة</div>
            </div>
            <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:85px; height:auto;">
        </div>

        <!-- اسم الفرع في الوسط -->
        <div style="text-align:center; font-size: 15px; font-weight: bold; margin-top: 4px; padding-bottom: 8px; border-bottom: 2px solid #000;">
            مركز الصيانة فرع جنزور
        </div>

        <!-- عنوان الإيصال -->
        <div style="text-align:center; font-weight: bold; font-size: 19px; margin: 12px 0 8px; ">
            <span style="border: 1.5px solid #000; padding: 4px 28px; display:inline-block;">{{ $isIncome ? 'إيصال قبض' : 'إيصال صرف' }}</span>
            @if ($copies > 1)
                <div style="font-size: 12px; font-weight: normal; margin-top: 4px;">النسخة {{ $copy === 1 ? 'الأولى' : 'الثانية' }}</div>
            @endif
        </div>

        <!-- رقم الإيصال والتاريخ محاذيان لليمين -->
        <div style="text-align:right; line-height: 1.9; margin-bottom: 8px;">
            <div>رقم الإيصال: <strong><bdi class="n">{{ $receipt->id }}</bdi></strong></div>
            <div>التاريخ: <strong><bdi class="n">{{ Fmt::date($receipt->transaction_date) }}</bdi></strong></div>
        </div>

        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="{{ $label }}">{{ $isIncome ? 'استلمنا من' : 'صُرف إلى' }}:</td>
                <td style="{{ $cell }}">{{ $party }}</td>
            </tr>
            <tr>
                <td style="{{ $label }}">الحساب:</td>
                <td style="{{ $cell }}">{{ $receipt->account->name ?? '-' }}</td>
            </tr>
            @if ($order)
                <tr>
                    <td style="{{ $label }}">أمر الصيانة:</td>
                    <td style="{{ $cell }}">
                        رقم <bdi class="n">{{ $order->id }}</bdi> —
                        {{ $order->car?->make }} {{ $order->car?->model }} — لوحة <bdi class="n">{{ $order->car?->license_plate }}</bdi>
                    </td>
                </tr>
            @endif
            <tr>
                <td style="{{ $label }}">المبلغ:</td>
                <td style="{{ $cell }} font-size: 16px;"><strong><bdi class="n">{{ Fmt::money($receipt->amount) }}</bdi> د.ل</strong></td>
            </tr>
            <!-- التفقيط تحت المبلغ وقبل طريقة الدفع -->
            <tr>
                <td style="{{ $label }}">المبلغ كتابة:</td>
                <td style="{{ $cell }}">{{ Fmt::tafqeet($receipt->amount) }}</td>
            </tr>
            <!-- "وذلك عن" تحت التفقيط -->
            <tr>
                <td style="{{ $label }}">وذلك عن:</td>
                <td style="{{ $cell }}">{{ $receipt->purpose ?: ($receipt->note ?: '-') }}</td>
            </tr>
            @if (filled($receipt->reference))
                <tr>
                    <td style="{{ $label }}">المرجع:</td>
                    <td style="{{ $cell }}">{{ $receipt->reference }}</td>
                </tr>
            @endif
            @if (! is_null($remaining))
                <tr>
                    <td style="{{ $label }}">المتبقي على الزبون:</td>
                    <td style="{{ $cell }}"><strong><bdi class="n">{{ Fmt::money($remaining) }}</bdi> د.ل</strong> (لأمر الصيانة رقم <bdi class="n">{{ $order->id }}</bdi>)</td>
                </tr>
            @endif
        </table>

        <!-- طريقة الدفع -->
        <div style="margin-top: 12px; font-weight: bold;">طريقة الدفع</div>
        <table style="width: 100%; border-collapse: collapse; margin-top: 4px; text-align: center;">
            <tr>
                @foreach ($split as $row)
                    <th style="{{ $cell }}">{{ $row['label'] }}</th>
                @endforeach
                <th style="{{ $cell }}">الإجمالي</th>
            </tr>
            <tr>
                @foreach ($split as $row)
                    <td style="{{ $cell }}"><bdi class="n">{{ Fmt::money($row['value']) }}</bdi></td>
                @endforeach
                <td style="{{ $cell }}"><strong><bdi class="n">{{ Fmt::money($receipt->amount) }}</bdi></strong></td>
            </tr>
        </table>

        <!-- التوقيعات: أمين الخزينة يمينا، والمستلم يسارا -->
        <div style="display: flex; justify-content: space-between; margin-top: 45px;">
            <div style="text-align: center;">أمين الخزينة:<br><br>____________________</div>
            <div style="text-align: center;">المستلم:<br><br>____________________</div>
        </div>

        <!-- التذييل: بيانات التواصل، وتاريخ الطباعة وعددها -->
        <div style="border-top: 1px solid #000; padding-top: 8px; font-size: 12px; text-align: center; margin-top: 30px; line-height: 1.8;">
            <div>www.aqssat.ly — الهواتف: <bdi class="n">0918043777</bdi> / <bdi class="n">0928043777</bdi></div>
            <div>
                تاريخ الطباعة: <bdi class="n">{{ now()->format(Fmt::DATETIME) }}</bdi>
                — عدد مرات الطباعة: <bdi class="n">{{ $printNo }}</bdi>
                @if ($copies > 1) — عدد النسخ: <bdi class="n">{{ $copies }}</bdi> @endif
            </div>
        </div>
    </div>

    @if ($copy < $copies)
        <div class="html2pdf__page-break"></div>
    @endif
@endfor
</div>
