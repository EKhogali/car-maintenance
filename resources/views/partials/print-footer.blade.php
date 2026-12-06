{{-- تذييل موحد ومضغوط لكل المطبوعات: سطران فقط (بيانات الشركة، ثم الموقع والبريد وبيانات الطباعة) --}}
@php
    $extra = $extra ?? null;
@endphp
<div style="border-top: 1px solid #000; padding-top: 4px; margin-top: 10px; font-size: 10.5px; text-align: center; line-height: 1.55; color: #000; direction: rtl;">
    <div>العنوان: طرابلس - فرع جنزور العلوي &nbsp;|&nbsp; الهاتف: <bdi style="unicode-bidi:isolate; direction:ltr; display:inline-block;">+218 92 804 3777</bdi> / <bdi style="unicode-bidi:isolate; direction:ltr; display:inline-block;">+218 91 804 3777</bdi></div>
    <div>
        الموقع: <bdi style="unicode-bidi:isolate; direction:ltr; display:inline-block;">www.aqssat.ly</bdi> &nbsp;|&nbsp; البريد: <bdi style="unicode-bidi:isolate; direction:ltr; display:inline-block;">cars@aqssat.ly</bdi>
        &nbsp;|&nbsp; طُبع: <bdi style="unicode-bidi:isolate; direction:ltr; display:inline-block;">{{ now()->format(\App\Support\Fmt::DATETIME) }}</bdi> — {{ auth()->user()?->name ?? '-' }}
        @if ($extra) — {!! $extra !!} @endif
    </div>
</div>
