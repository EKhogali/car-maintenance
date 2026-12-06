<x-filament-panels::page>
    {{ $this->form }}

    @php($r = $this->getReport())
    @php($fmt = fn($v) => \App\Support\Fmt::money($v) . ' د.ل')

    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:.7rem;">
        @foreach ([['إيراد الخدمات', $r['services'], '#10b981'], ['مكسب قطع الغيار', $r['parts'], '#2A7FC0'], ['المجموع', $r['total'], '#1B2A6B'], ['عدد الأوامر', $r['count'], '#94a3b8']] as [$t, $v, $c])
            <div style="border:1px solid #e2e8f0; border-right:4px solid {{ $c }}; border-radius:.6rem; padding:.55rem .8rem; background:#fff;">
                <div style="font-size:.75rem; color:#64748b;">{{ $t }}</div>
                <div style="font-size:1.3rem; font-weight:800; color:#1B2A6B;">{{ $t === 'عدد الأوامر' ? $v : $fmt($v) }}</div>
            </div>
        @endforeach
    </div>

    <div style="font-weight:700; margin-top:1rem;">حسب الشهر</div>
    <div style="overflow-x:auto;">
        <table style="width:100%; border-collapse:collapse; font-size:.85rem;">
            <thead><tr style="text-align:right; border-bottom:2px solid #1B2A6B;"><th style="padding:.35rem">الشهر</th><th>الأوامر</th><th>إيراد الخدمات</th><th>مكسب القطع</th><th>المجموع</th></tr></thead>
            <tbody>
                @foreach ($r['months'] as $m => $x)
                    <tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:.3rem"><bdi>{{ $m }}</bdi></td><td>{{ $x['count'] }}</td><td>{{ $fmt($x['services']) }}</td><td>{{ $fmt($x['parts']) }}</td><td><strong>{{ $fmt($x['services'] + $x['parts']) }}</strong></td></tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div style="font-weight:700; margin-top:1rem;">تفصيل الأوامر</div>
    <div style="overflow-x:auto;">
        <table style="width:100%; border-collapse:collapse; font-size:.85rem;">
            <thead><tr style="text-align:right; border-bottom:2px solid #1B2A6B;"><th style="padding:.35rem">الأمر</th><th>التاريخ</th><th>الزبون</th><th>إيراد الخدمات</th><th>مكسب القطع</th><th>المجموع</th><th>الحالة</th></tr></thead>
            <tbody>
                @forelse ($r['rows'] as $o)
                    <tr style="border-bottom:1px solid #e2e8f0;">
                        <td style="padding:.3rem"><a href="{{ $this->orderUrl($o->id) }}" style="color:#2A7FC0; text-decoration:underline;">#{{ $o->id }}</a></td>
                        <td><bdi>{{ \App\Support\Fmt::date($o->service_date) }}</bdi></td>
                        <td>{{ $o->car?->customer?->name ?? '-' }}</td>
                        <td>{{ $fmt($o->services_revenue) }}</td>
                        <td>{{ $fmt($o->parts_profit_calc) }}</td>
                        <td><strong>{{ $fmt($o->services_revenue + $o->parts_profit_calc) }}</strong></td>
                        <td>{{ $o->closed_at ? 'مقفل' : 'مفتوح' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="padding:.8rem; text-align:center; color:#64748b;">لا توجد أوامر في هذه الفترة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
