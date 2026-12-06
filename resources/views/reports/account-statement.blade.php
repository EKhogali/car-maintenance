{{-- كشف حركة حساب من دليل الحسابات؛ يُستخدم في الشاشة (بروابط) وفي الطباعة --}}
@php
    use App\Support\Fmt;
    $cell = 'padding: 6px 8px; border: 1px solid #999;';
    $head = $cell . ' font-weight: bold; border-bottom: 2px solid #000;';
    $link = $print ? '' : 'color:#2A7FC0; text-decoration: underline;';
@endphp
<style>.ledger bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
<div class="ledger" style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 13px; {{ $print ? 'padding: 16px;' : '' }}" dir="rtl">
    @if (! $st)
        <p>اختر حسابا لعرض الكشف.</p>
    @else
        @if ($print)
            <div style="display:flex; align-items:center; justify-content:space-between;">
                <div>
                    <div style="font-size: 19px; font-weight: bold;">شركة أقساط لبيع السيارات</div>
                    <div style="font-size: 12px;">ذات مسؤولية محدودة</div>
                </div>
                <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:70px; height:auto;">
            </div>
            <div style="text-align:center; font-weight: bold; padding-bottom: 6px; border-bottom: 2px solid #000;">مركز الصيانة فرع جنزور</div>
            <div style="text-align:center; font-weight: bold; font-size: 17px; margin: 10px 0;">كشف حركة حساب: {{ $st['account']->name }}</div>
        @endif

        <div style="margin-bottom: 8px; line-height: 1.8;">
            نوع الحساب: <strong>{{ $st['type_label'] }}</strong> (طبيعته {{ $st['nature'] }})
            — الرصيد الافتتاحي: <strong><bdi>{{ Fmt::money($st['opening_balance']) }}</bdi></strong>
            @if ($st['opening_date']) بتاريخ <bdi>{{ $st['opening_date'] }}</bdi> @endif
            <br>
            الفترة: من <bdi>{{ Fmt::date($st['from']) }}</bdi> إلى <bdi>{{ Fmt::date($st['to']) }}</bdi>
            @if ($print) — تاريخ الطباعة: <bdi>{{ now()->format(Fmt::DATETIME) }}</bdi> — طبع بواسطة: {{ auth()->user()?->name }} @endif
        </div>

        <table style="width: 100%; border-collapse: collapse; text-align: center;">
            <thead>
                <tr>
                    <th style="{{ $head }}">التاريخ</th>
                    <th style="{{ $head }}">رقم الإيصال</th>
                    <th style="{{ $head }}">النوع</th>
                    <th style="{{ $head }}">الزبون / الجهة</th>
                    <th style="{{ $head }}">أمر الصيانة</th>
                    <th style="{{ $head }}">وذلك عن</th>
                    <th style="{{ $head }}">مدين (صرف)</th>
                    <th style="{{ $head }}">دائن (قبض)</th>
                    <th style="{{ $head }}">الرصيد</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="{{ $cell }}" colspan="8"><strong>رصيد أول المدة</strong></td>
                    <td style="{{ $cell }}"><strong><bdi>{{ Fmt::money($st['opening']) }}</bdi></strong></td>
                </tr>
                @forelse ($st['lines'] as $r)
                    <tr>
                        <td style="{{ $cell }}"><bdi>{{ $r['date'] }}</bdi></td>
                        <td style="{{ $cell }}">
                            @if ($print || ! $r['receipt_url']) <bdi>{{ $r['receipt_id'] }}</bdi> @else <a href="{{ $r['receipt_url'] }}" style="{{ $link }}"><bdi>{{ $r['receipt_id'] }}</bdi></a> @endif
                        </td>
                        <td style="{{ $cell }}">{{ $r['type'] }}</td>
                        <td style="{{ $cell }}">
                            @if (! $print && $r['party_url']) <a href="{{ $r['party_url'] }}" style="{{ $link }}">{{ $r['party'] }}</a> @else {{ $r['party'] }} @endif
                        </td>
                        <td style="{{ $cell }}">
                            @if ($r['order_id'])
                                @if ($print) <bdi>{{ $r['order_id'] }}</bdi> @else <a href="{{ $r['order_url'] }}" style="{{ $link }}"><bdi>{{ $r['order_id'] }}</bdi></a> @endif
                            @else - @endif
                        </td>
                        <td style="{{ $cell }} text-align:right;">{{ $r['purpose'] ?: '-' }}</td>
                        <td style="{{ $cell }}"><bdi>{{ $r['debit'] ? Fmt::money($r['debit']) : '' }}</bdi></td>
                        <td style="{{ $cell }}"><bdi>{{ $r['credit'] ? Fmt::money($r['credit']) : '' }}</bdi></td>
                        <td style="{{ $cell }}"><bdi>{{ Fmt::money($r['balance']) }}</bdi></td>
                    </tr>
                @empty
                    <tr><td style="{{ $cell }}" colspan="9">لا توجد حركات في هذه الفترة</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td style="{{ $cell }} border-top: 2px solid #000;" colspan="6"><strong>الإجمالي / رصيد آخر المدة</strong></td>
                    <td style="{{ $cell }} border-top: 2px solid #000;"><strong><bdi>{{ Fmt::money($st['debit']) }}</bdi></strong></td>
                    <td style="{{ $cell }} border-top: 2px solid #000;"><strong><bdi>{{ Fmt::money($st['credit']) }}</bdi></strong></td>
                    <td style="{{ $cell }} border-top: 2px solid #000;"><strong><bdi>{{ Fmt::money($st['closing']) }}</bdi></strong></td>
                </tr>
            </tfoot>
        </table>

        @unless ($print)
            <p style="margin-top: 8px; font-size: 12px; color: #6E6E6E;">
                يحسب الكشف الإيصالات المؤكدة فقط (وتُضاف المسودات من خيار «تضمين الإيصالات غير المؤكدة») من تاريخ الرصيد الافتتاحي فما بعد. الرصيد الافتتاحي وتاريخه يُضبطان من شاشة الحساب في دليل الحسابات.
            </p>
        @endunless
    @endif
    @if ($print)
        @include('partials.print-footer')
    @endif
</div>
