<x-filament-widgets::widget>
    {{-- فاصل بسيط ثم بطاقات التعريف (الاسم كبير وتحته معلومات أساسية) --}}
    <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: .2rem 0 .8rem;">
    <div class="oe-grid">
        @foreach ($this->getEntities() as $e)
            <div class="oe-card">
                <div class="oe-kind">{{ $e['kind'] }} @if ($e['badge']) <span class="oe-badge">{{ $e['badge'] }}</span> @endif</div>
                <div class="oe-name">
                    @if ($e['url']) <a href="{{ $e['url'] }}">{{ $e['name'] }}</a> @else {{ $e['name'] }} @endif
                </div>
                <dl class="oe-rows">
                    @foreach ($e['rows'] as [$k, $v])
                        <div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>
                    @endforeach
                </dl>
            </div>
        @endforeach
    </div>

    <style>
        .oe-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: .75rem; }
        .oe-card { border: 1px solid #cfe3f3; border-radius: .7rem; padding: .7rem .9rem; background: #fbfdff; }
        .oe-kind { font-size: .7rem; color: #64748b; letter-spacing: .02em; }
        .oe-badge { background: #1B2A6B; color: #fff; border-radius: .6rem; padding: 0 .45rem; margin-inline-start: .3rem; font-size: .65rem; }
        .oe-name { font-size: 1.35rem; font-weight: 800; color: #1B2A6B; line-height: 1.4; margin-bottom: .2rem; }
        .oe-name a { color: inherit; text-decoration: none; } .oe-name a:hover { text-decoration: underline; }
        .oe-rows { margin: 0; display: grid; gap: .1rem; }
        .oe-rows > div { display: flex; justify-content: space-between; gap: .6rem; font-size: .78rem; border-top: 1px dashed #e2e8f0; padding: .15rem 0; }
        .oe-rows dt { color: #64748b; } .oe-rows dd { margin: 0; font-weight: 600; color: #0f172a; text-align: end; }
        .dark .oe-card { background: rgb(17 24 39); border-color: rgb(55 65 81); }
        .dark .oe-name, .dark .oe-rows dd { color: #e5edf7; }
    </style>
</x-filament-widgets::widget>
