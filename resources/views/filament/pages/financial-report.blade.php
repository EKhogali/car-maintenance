<x-filament-panels::page>
    @php($totals = $this->getTotals())

    {{-- الإجماليات تتبع الفلاتر والبحث (كل الصفوف المطابقة وليس الصفحة الحالية فقط) --}}
    <div class="tr-cards">
        <div class="tr-card tr-in">
            <span class="tr-label">إجمالي القبض</span>
            <span class="tr-value">{{ number_format($totals['income'], 3) }} <small>د.ل</small></span>
            <span class="tr-sub">{{ number_format($totals['income_count']) }} إيصال</span>
        </div>
        <div class="tr-card tr-out">
            <span class="tr-label">إجمالي الصرف</span>
            <span class="tr-value">{{ number_format($totals['expense'], 3) }} <small>د.ل</small></span>
            <span class="tr-sub">{{ number_format($totals['expense_count']) }} إيصال</span>
        </div>
        <div class="tr-card tr-in">
            <span class="tr-label">الخصم المكتسب (إيراد غير نقدي)</span>
            <span class="tr-value">{{ number_format($totals['earned_discount'], 3) }} <small>د.ل</small></span>
            <span class="tr-sub">من خصومات الموردين على أوامر الصيانة في الفترة</span>
        </div>
        <div class="tr-card tr-net">
            <span class="tr-label">الصافي (قبض − صرف)</span>
            <span class="tr-value">{{ number_format($totals['net'], 3) }} <small>د.ل</small></span>
            <span class="tr-sub">
                @foreach ($totals['split'] as $label => $v)
                    @if ($v['income'] || $v['expense'])
                        {{ $label }}: {{ number_format($v['income'] - $v['expense'], 3) }}@if (! $loop->last) · @endif
                    @endif
                @endforeach
            </span>
        </div>
    </div>

    {{ $this->table }}

    <style>
        .tr-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; }
        .tr-card { display: flex; flex-direction: column; gap: .25rem; padding: 1.1rem 1.25rem; background: #fff; border: 1px solid #e6eef6; border-radius: 1rem; border-top: 4px solid #2A7FC0; }
        .tr-in { border-top-color: #10b981; }
        .tr-out { border-top-color: #f43f5e; }
        .tr-net { border-top-color: #1B2A6B; }
        .tr-label { font-size: .85rem; color: #6E6E6E; }
        .tr-value { font-size: 1.6rem; font-weight: 800; color: #1B2A6B; }
        .tr-value small { font-size: .8rem; font-weight: 600; color: #6E6E6E; }
        .tr-sub { font-size: .78rem; color: #6E6E6E; }
        .dark .tr-card { background: rgb(17 24 39); border-color: rgb(55 65 81); }
        .dark .tr-value { color: #e5edf7; }
    </style>
</x-filament-panels::page>
