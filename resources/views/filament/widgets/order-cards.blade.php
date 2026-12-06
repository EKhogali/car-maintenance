<x-filament-widgets::widget>
    {{-- بطاقات مضغوطة؛ أزرار الإجراءات داخل البطاقة نفسها --}}
    @if ($this->record)
        <div class="oc-banner">
            <span class="oc-banner-no">أمر صيانة رقم {{ $this->record->id }}</span>
            <span class="oc-banner-sub">{{ $this->record->car?->customer?->name }} — {{ trim(($this->record->car?->make ?? '') . ' ' . ($this->record->car?->model ?? '')) }} — {{ $this->record->car?->license_plate }}</span>
        </div>
    @endif
    <div class="oc-grid">
        @foreach ($this->getCards() as $card)
            <div class="oc-card oc-{{ $card['color'] }}">
                <div class="oc-title">{{ $card['title'] }}</div>
                <div class="oc-value">{{ $card['value'] }}</div>
                @if ($card['sub'])
                    <div class="oc-sub">{{ $card['sub'] }}</div>
                @endif
                @if ($card['buttons'])
                    <div class="oc-btns">
                        @foreach ($card['buttons'] as $b)
                            @if (isset($b['event']))
                                <button type="button" class="oc-btn {{ ($b['primary'] ?? false) ? 'oc-btn-primary' : '' }}" x-on:click="$wire.dispatch('{{ $b['event'] }}')">{{ $b['label'] }}</button>
                            @else
                                <a href="{{ $b['url'] }}" class="oc-btn {{ ($b['primary'] ?? false) ? 'oc-btn-primary' : '' }}">{{ $b['label'] }}</a>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <style>
        .oc-banner { display: flex; align-items: baseline; gap: 1rem; flex-wrap: wrap; margin-bottom: .6rem; padding-bottom: .4rem; border-bottom: 2px solid #1B2A6B; }
        .oc-banner-no { font-size: 1.9rem; font-weight: 800; color: #1B2A6B; line-height: 1.3; }
        .oc-banner-sub { font-size: .95rem; color: #475569; }
        .dark .oc-banner-no { color: #e5edf7; }
        .oc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(215px, 1fr)); grid-auto-rows: 1fr; gap: .6rem; }
        .oc-card { display: flex; flex-direction: column; background: #fff; border: 1px solid #e2e8f0; border-radius: .6rem; padding: .55rem .8rem; border-right: 4px solid #94a3b8; }
        .oc-primary { border-right-color: #2A7FC0; } .oc-success { border-right-color: #10b981; } .oc-danger { border-right-color: #f43f5e; }
        .oc-warning { border-right-color: #f59e0b; } .oc-info { border-right-color: #3AA6D8; }
        .oc-title { font-size: .72rem; color: #64748b; }
        .oc-value { font-size: 1.05rem; font-weight: 700; color: #1B2A6B; line-height: 1.5; }
        .oc-sub { font-size: .7rem; color: #64748b; line-height: 1.3; }
        .oc-btns { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: auto; padding-top: .4rem; }
        .oc-btn { font-size: .72rem; padding: .18rem .55rem; border-radius: .4rem; border: 1px solid #cbd5e1; background: #f8fafc; color: #1B2A6B; text-decoration: none; cursor: pointer; }
        .oc-btn:hover { background: #eef6fc; }
        .oc-btn-primary { background: #2A7FC0; border-color: #2A7FC0; color: #fff; }
        .oc-btn-primary:hover { background: #1B2A6B; }
        .dark .oc-card { background: rgb(17 24 39); border-color: rgb(55 65 81); }
        .dark .oc-value { color: #e5edf7; }
    </style>
</x-filament-widgets::widget>
