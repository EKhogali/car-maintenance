<style>bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
{{-- تقرير الخزينة المطبوع: نفس الفلاتر والترتيب المطبقة في الشاشة --}}
@php
    $cell = 'padding: 5px 6px; border: 1px solid #d6e6f3;';
    $head = $cell . ' font-weight:bold; border-bottom: 2px solid #000;';
    $statusLabels = \App\Models\Treasury::statusLabels();
@endphp
<div style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 12px; padding: 16px;" dir="rtl">

    <div style="display:flex; align-items:center; border-bottom:2px solid #1B2A6B; padding-bottom:8px; margin-bottom:12px;">
        <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:70px; height:auto; margin-left:20px;">
        <div style="flex:1;">
            <h2 style="margin:0; color:#1B2A6B;">شركة أقساط لبيع السيارات</h2>
            <p style="margin:0;">مركز الصيانة فرع جنزور</p>
        </div>
        <div style="text-align:left; font-size:12px; line-height:1.7;">
            <div>تاريخ الطباعة: <strong>{{ now()->format(\App\Support\Fmt::DATETIME) }}</strong> — طبع بواسطة: <strong>{{ auth()->user()?->name }}</strong></div>
            <div>بواسطة: <strong>{{ auth()->user()?->name }}</strong></div>
        </div>
    </div>

    <div style="text-align:center; color:#1B2A6B; border-right:4px solid #3AA6D8; padding: 6px; font-weight: bold; font-size: 17px;">
        تقرير الخزينة
    </div>

    @if (count($filters))
        <div style="margin: 8px 0; font-size: 12px; color:#333;">
            <strong>الفلاتر:</strong> {{ implode(' ، ', $filters) }}
        </div>
    @endif

    <table style="width:100%; border-collapse:collapse; margin: 10px 0;">
        <tr>
            <td style="{{ $cell }}"><strong>إجمالي القبض:</strong> {{ number_format($totals['income'], 3) }} د.ل ({{ $totals['income_count'] }} إيصال)</td>
            <td style="{{ $cell }}"><strong>إجمالي الصرف:</strong> {{ number_format($totals['expense'], 3) }} د.ل ({{ $totals['expense_count'] }} إيصال)</td>
            <td style="{{ $cell }}"><strong>الصافي:</strong> {{ number_format($totals['net'], 3) }} د.ل</td>
            <td style="{{ $cell }}"><strong>الخصم المكتسب (إيراد):</strong> {{ number_format($totals['earned_discount'], 3) }} د.ل</td>
        </tr>
    </table>

    <table style="width:100%; border-collapse:collapse; margin-bottom: 12px;">
        <tr>
            <td style="{{ $head }}">طريقة الدفع</td>
            @foreach ($totals['split'] as $label => $v)
                <td style="{{ $head }} text-align:center;">{{ $label }}</td>
            @endforeach
        </tr>
        <tr>
            <td style="{{ $cell }}">قبض</td>
            @foreach ($totals['split'] as $v)
                <td style="{{ $cell }} text-align:center;">{{ number_format($v['income'], 3) }}</td>
            @endforeach
        </tr>
        <tr>
            <td style="{{ $cell }}">صرف</td>
            @foreach ($totals['split'] as $v)
                <td style="{{ $cell }} text-align:center;">{{ number_format($v['expense'], 3) }}</td>
            @endforeach
        </tr>
    </table>

    <table style="width:100%; border-collapse:collapse;">
        <thead>
            <tr>
                <th style="{{ $head }}">#</th>
                <th style="{{ $head }}">رقم الإيصال</th>
                <th style="{{ $head }}">التاريخ</th>
                <th style="{{ $head }}">النوع</th>
                <th style="{{ $head }}">الحالة</th>
                <th style="{{ $head }}">الحساب</th>
                <th style="{{ $head }}">أمر الصيانة / الزبون</th>
                <th style="{{ $head }}">قبض</th>
                <th style="{{ $head }}">صرف</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $row)
                <tr style="page-break-inside: avoid;">
                    <td style="{{ $cell }}">{{ $i + 1 }}</td>
                    <td style="{{ $cell }}">{{ $row->id }}</td>
                    <td style="{{ $cell }}">{{ $row->transaction_date ? \App\Support\Fmt::date($row->transaction_date) : '-' }}</td>
                    <td style="{{ $cell }}">{{ $row->type === 'income' ? 'قبض' : 'صرف' }}</td>
                    <td style="{{ $cell }}">{{ $statusLabels[$row->status] ?? $row->status }}</td>
                    <td style="{{ $cell }}">{{ $row->account->name ?? '-' }}</td>
                    <td style="{{ $cell }}">
                        @if ($row->maintenance_record_id)
                            #{{ $row->maintenance_record_id }} — {{ $row->maintenanceRecord?->car?->customer?->name ?? '-' }}
                        @else
                            -
                        @endif
                    </td>
                    <td style="{{ $cell }}">{{ $row->type === 'income' ? number_format($row->amount, 3) : '' }}</td>
                    <td style="{{ $cell }}">{{ $row->type === 'expense' ? number_format($row->amount, 3) : '' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="{{ $cell }} text-align:center;">لا توجد حركات مطابقة للفلاتر</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="7" style="{{ $cell }} text-align:left; font-weight:bold;">الإجمالي</td>
                <td style="{{ $cell }} font-weight:bold;">{{ number_format($totals['income'], 3) }}</td>
                <td style="{{ $cell }} font-weight:bold;">{{ number_format($totals['expense'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div style="display:flex; justify-content:space-between; margin-top: 40px; font-size: 13px;">
        <div>توقيع المحاسب: ....................</div>
        <div>توقيع المدير: ....................</div>
    </div>
    @include('partials.print-footer')
</div>
