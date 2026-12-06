{{-- مستحقات الفنيين: ملخص لكل الفنيين، وكشف حساب للفني المختار. بلا ألوان تعبئة في الطباعة. --}}
@php
    use App\Support\Fmt;
    $cell = 'padding: 6px 8px; border: 1px solid #999;';
    $head = $cell . ' font-weight: bold; border-bottom: 2px solid #000;';
    $link = $print ? '' : 'color:#2A7FC0; text-decoration: underline;';
@endphp
<style>.mst bdi { unicode-bidi: isolate; padding: 0 2px; }</style>
<div class="mst" style="font-family: Arial, sans-serif; direction: rtl; color: #000; font-size: 13px; {{ $print ? 'padding: 16px;' : '' }}" dir="rtl">
    @if ($print)
        <div style="display:flex; align-items:center; justify-content:space-between;">
            <div>
                <div style="font-size: 19px; font-weight: bold;">شركة أقساط لبيع السيارات</div>
                <div style="font-size: 12px;">ذات مسؤولية محدودة</div>
            </div>
            <img src="{{ asset('images/logo-cropped.png') }}" alt="logo" style="width:70px; height:auto;">
        </div>
        <div style="text-align:center; font-weight: bold; padding-bottom: 6px; border-bottom: 2px solid #000;">مركز الصيانة فرع جنزور</div>
        <div style="text-align:center; font-weight: bold; font-size: 17px; margin: 10px 0;">
            {{ $statement ? 'كشف حساب الفني: ' . $statement['mechanic']?->name : 'مستحقات الفنيين' }}
        </div>
        <div style="margin-bottom: 8px;">تاريخ الطباعة: <bdi>{{ now()->format(Fmt::DATETIME) }}</bdi> — طبع بواسطة: {{ auth()->user()?->name }}</div>
    @endif

    @if ($statement)
        <div style="margin-bottom: 8px;">
            الفترة: من <bdi>{{ Fmt::date($statement['from']) }}</bdi> إلى <bdi>{{ Fmt::date($statement['to']) }}</bdi>
        </div>
        <table style="width: 100%; border-collapse: collapse; text-align: center;">
            <thead>
                <tr>
                    <th style="{{ $head }}">التاريخ</th>
                    <th style="{{ $head }}">البيان</th>
                    <th style="{{ $head }}">مستحق له (دائن)</th>
                    <th style="{{ $head }}">مدفوع له (مدين)</th>
                    <th style="{{ $head }}">الرصيد المطلوب له</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="{{ $cell }}" colspan="4"><strong>رصيد أول المدة</strong></td>
                    <td style="{{ $cell }}"><strong><bdi>{{ Fmt::money($statement['opening']) }}</bdi></strong></td>
                </tr>
                @forelse ($statement['lines'] as $r)
                    <tr>
                        <td style="{{ $cell }}"><bdi>{{ $r['date'] }}</bdi></td>
                        <td style="{{ $cell }} text-align:right;">
                            @if ($print) {{ $r['desc'] }} @else <a href="{{ $r['url'] }}" style="{{ $link }}">{{ $r['desc'] }}</a> @endif
                        </td>
                        <td style="{{ $cell }}"><bdi>{{ $r['credit'] ? Fmt::money($r['credit']) : '' }}</bdi></td>
                        <td style="{{ $cell }}"><bdi>{{ $r['debit'] ? Fmt::money($r['debit']) : '' }}</bdi></td>
                        <td style="{{ $cell }}"><bdi>{{ Fmt::money($r['balance']) }}</bdi></td>
                    </tr>
                @empty
                    <tr><td style="{{ $cell }}" colspan="5">لا توجد حركات في هذه الفترة</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td style="{{ $cell }} border-top: 2px solid #000;" colspan="2"><strong>الإجمالي / الرصيد المطلوب له</strong></td>
                    <td style="{{ $cell }} border-top: 2px solid #000;"><strong><bdi>{{ Fmt::money($statement['credit']) }}</bdi></strong></td>
                    <td style="{{ $cell }} border-top: 2px solid #000;"><strong><bdi>{{ Fmt::money($statement['debit']) }}</bdi></strong></td>
                    <td style="{{ $cell }} border-top: 2px solid #000;"><strong><bdi>{{ Fmt::money($statement['closing']) }}</bdi></strong></td>
                </tr>
            </tfoot>
        </table>
    @else
        <div style="margin-bottom: 8px;">الأرصدة حتى تاريخ: <bdi>{{ $to ? Fmt::date($to) : 'اليوم' }}</bdi></div>
        <table style="width: 100%; border-collapse: collapse; text-align: center;">
            <thead>
                <tr>
                    <th style="{{ $head }}">الفني</th>
                    <th style="{{ $head }}">إجمالي المستحق</th>
                    <th style="{{ $head }}">إجمالي المدفوع</th>
                    <th style="{{ $head }}">الرصيد المطلوب له</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($summary as $r)
                    <tr>
                        <td style="{{ $cell }}">@if ($print) {{ $r['name'] }} @else <a href="{{ $r['url'] }}" style="{{ $link }}">{{ $r['name'] }}</a> @endif</td>
                        <td style="{{ $cell }}"><bdi>{{ Fmt::money($r['accrued']) }}</bdi></td>
                        <td style="{{ $cell }}"><bdi>{{ Fmt::money($r['paid']) }}</bdi></td>
                        <td style="{{ $cell }}"><strong><bdi>{{ Fmt::money($r['balance']) }}</bdi></strong></td>
                    </tr>
                @empty
                    <tr><td style="{{ $cell }}" colspan="4">لا توجد استحقاقات مثبتة بعد</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @unless ($print)
        <p style="margin-top: 8px; font-size: 12px; color: #6E6E6E;">
            يُثبت استحقاق الفني عن أمر الصيانة تلقائيا عندما يغطي المحصَّل من الزبون (الدفعة المقدمة + أوامر القبض المؤكدة) نصيب الفني.
            والصرف للفني يكون بإذن صرف تختار فيه الفني.
        </p>
    @endunless
    @if ($print)
        @include('partials.print-footer')
    @endif
</div>
