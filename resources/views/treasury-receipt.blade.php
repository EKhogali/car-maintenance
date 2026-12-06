{{--
    أمر القبض / الصرف المطبوع.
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
        ? ($receipt->customer?->name ?? $customer?->name ?? $receipt->account->name ?? '-')
        : ($receipt->supplier?->name ?? $receipt->mechanic?->name ?? $customer?->name ?? $receipt->account->name ?? '-');
    $split = collect(\App\Models\Treasury::PAYMENT_SPLIT)
        ->map(fn($label, $field) => ['label' => $label, 'value' => (float) $receipt->{$field}])
        ->filter(fn($row) => $row['value'] > 0);
    // المتبقي بعد هذا الإيصال لحظة صدوره: على الزبون (قبض) أو للمورد/الفني (صرف)
    $remainingInfo = $receipt->remainingInfo();
    $creatorName = $receipt->creator?->name;
    $cell = 'padding: 7px 8px; border: 1px solid #555;';
    $label = $cell . ' width: 26%; font-weight: bold;';
@endphp
<style>
    .rcpt { direction: rtl; text-align: right; unicode-bidi: embed; }
    .rcpt .n { unicode-bidi: isolate; direction: ltr; display: inline-block; padding: 0 3px; }
    .rcpt td, .rcpt th, .rcpt div { direction: rtl; }
    .rcpt .n, .rcpt .ltr { direction: ltr; }
</style>
<div class="rcpt" style="font-family: Arial, sans-serif; direction: rtl; text-align: right; color: #000; font-size: 14px;" dir="rtl" lang="ar">
@for ($copy = 1; $copy <= $copies; $copy++)
    {{-- عند طباعة نسختين: كل نسخة بارتفاع صفحة A4 بالضبط (مكتبة الطباعة تعرض المحتوى بعرض 210mm وتقطعه كل 297mm)،
         فتبدأ النسخة الثانية في أول الصفحة الثانية كاملة بدل أن تُقطع عند فاصل الصفحات --}}
    <div style="padding: 20px; box-sizing: border-box; {{ $copies > 1 ? 'height: 296.5mm; overflow: hidden;' : '' }}">

        <!-- الرأس: اسم الشركة وتحته "ذات مسؤولية محدودة" يمينا، والشعار يسارا -->
        <div style="display:flex; align-items:center; justify-content:space-between;">
            <div style="text-align:right;">
                <div style="font-size: 20px; font-weight: bold;">شركة أقساط لبيع السيارات</div>
                <div style="font-size: 16px; font-weight: bold; margin-top: 2px;">ذات مسؤولية محدودة</div>
            </div>
            <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:85px; height:auto;">
        </div>

        <!-- اسم الفرع في الوسط -->
        <div style="text-align:center; font-size: 15px; font-weight: bold; margin-top: 4px; padding-bottom: 8px; border-bottom: 2px solid #000;">
            مركز الصيانة فرع جنزور
        </div>

        <!-- عنوان الإيصال -->
        <div style="text-align:center; font-weight: bold; font-size: 19px; margin: 12px 0 8px; ">
            <span style="border: 1.5px solid #000; padding: 4px 28px; display:inline-block;">{{ $isIncome ? 'أمر قبض' : 'إذن صرف' }}</span>
            @if ($copies > 1)
                <div style="font-size: 12px; font-weight: normal; margin-top: 4px;">{{ $copy === 1 ? 'نسخة الشركة' : 'نسخة الزبون' }}</div>
            @endif
        </div>

        @if (! $receipt->isConfirmed())
            <div style="text-align:center; font-size: 12px; margin-bottom: 4px;">إيصال مؤقت غير معتمد (مرجع داخلي <bdi class="n">{{ $receipt->id }}</bdi>)</div>
        @endif
        <!-- رقم الإيصال والتاريخ محاذيان لليمين -->
        <div style="text-align:right; line-height: 1.9; margin-bottom: 8px;">
            <div>رقم الإيصال: <strong><bdi class="n">{{ $receipt->display_no }}</bdi></strong></div>
            <div>التاريخ: <strong><bdi class="n">{{ Fmt::date($receipt->transaction_date) }}</bdi></strong></div>
        </div>

        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="{{ $label }}">{{ $isIncome ? 'استلمت من' : 'صُرف إلى' }}:</td>
                <td style="{{ $cell }}">{{ $party }}</td>
            </tr>
            <tr>
                <td style="{{ $label }}">الحساب:</td>
                <td style="{{ $cell }}">{{ $receipt->account->name ?? '-' }}</td>
            </tr>
            @if ($isIncome && $receipt->receiptType)
                <tr>
                    <td style="{{ $label }}">نوع القبض:</td>
                    <td style="{{ $cell }}">{{ $receipt->receiptType->name }}</td>
                </tr>
            @endif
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
            @if ($remainingInfo)
                <tr>
                    <td style="{{ $label }} border-width: 2px;">{{ $remainingInfo['label'] }}:</td>
                    <td style="{{ $cell }} border-width: 2px; font-size: 16px;"><strong><bdi class="n">{{ Fmt::money($remainingInfo['value']) }}</bdi> د.ل</strong> ({{ $remainingInfo['scope'] }})</td>
                </tr>
            @endif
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

        <!-- التوقيع: أمين الخزينة وحده على اليسار، بلا خط تحته (مساحة فارغة للتوقيع) -->
        <div style="display: flex; justify-content: flex-end; margin-top: 40px;">
            <div style="text-align: center; min-width: 200px; font-weight: bold; padding-bottom: 50px;">
                @if ($creatorName)
                    <div style="font-weight: normal; margin-bottom: 4px;">{{ $creatorName }}</div>
                @endif
                أمين الخزينة
            </div>
        </div>

        <!-- التذييل: بيانات التواصل (من الإيصال الورقي للشركة)، ثم تاريخ الطباعة وعددها -->
        <div style="border-top: 1px solid #000; padding-top: 8px; font-size: 12px; text-align: center; margin-top: 20px; line-height: 1.9;">
            <div>العنوان: طرابلس - فرع جنزور العلوي</div>
            <div>
                الهاتف: <bdi class="n">+218 92 804 3777</bdi> &nbsp;|&nbsp; <bdi class="n">+218 91 804 3777</bdi>
            </div>
            <div>
                الموقع: <bdi class="n">www.aqssat.ly</bdi> &nbsp;|&nbsp; البريد: <bdi class="n">cars@aqssat.ly</bdi>
            </div>
            <div style="font-size: 11px; margin-top: 4px;">
                تاريخ الطباعة: <bdi class="n">{{ now()->format(Fmt::DATETIME) }}</bdi>
                — طبع بواسطة: {{ auth()->user()?->name ?? '-' }}
                @if ($creatorName) — أدخل السجل: {{ $creatorName }} @endif
                — عدد مرات الطباعة: <bdi class="n">{{ $printNo }}</bdi>
                @if ($copies > 1) — عدد النسخ: <bdi class="n">{{ $copies }}</bdi> @endif
            </div>
        </div>
    </div>

@endfor
</div>
