<x-filament-widgets::widget>
    <div class="qa-sections">
        @foreach ($this->getSections() as $section)
            <section class="qa-section">
                <header class="qa-section-head">
                    <span class="qa-section-icon">
                        <x-filament::icon :icon="$section['icon']" class="h-5 w-5" />
                    </span>
                    <div>
                        <h2 class="qa-section-title">{{ $section['title'] }}</h2>
                        <p class="qa-section-desc">{{ $section['description'] }}</p>
                    </div>
                </header>

                <div class="qa-grid">
                    @foreach ($section['cards'] as $card)
                        <div class="qa-card">
                            <a href="{{ $card['url'] }}" class="qa-main">
                                <span class="qa-icon">
                                    <x-filament::icon :icon="$card['icon']" class="h-5 w-5" />
                                </span>
                                <span class="qa-text">
                                    <span class="qa-title">{{ $card['title'] }}</span>
                                    <span class="qa-desc">{{ $card['description'] }}</span>
                                </span>
                                @if (! is_null($card['count']))
                                    <span class="qa-count">{{ number_format($card['count']) }}</span>
                                @endif
                            </a>
                            @if ($card['create'])
                                <a href="{{ $card['create'] }}" class="qa-add">+ إضافة جديد</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>

    {{-- ألوان الشعار: أزرق داكن #1B2A6B، أزرق #2A7FC0، سماوي #3AA6D8، رمادي #6E6E6E --}}
    <style>
        .qa-sections { display: flex; flex-direction: column; gap: 1.1rem; }
        .qa-section-head { display: flex; align-items: center; gap: .75rem; margin-bottom: .55rem; padding-bottom: .35rem; border-bottom: 2px solid #e6eef6; }
        .qa-section-icon { display: grid; place-items: center; width: 1.9rem; height: 1.9rem; border-radius: .5rem; background: linear-gradient(135deg, #1B2A6B, #2A7FC0); color: #fff; }
        .qa-section-title { margin: 0; font-size: 1rem; font-weight: 800; color: #1B2A6B; }
        .qa-section-desc { margin: 0; font-size: .72rem; color: #6E6E6E; }
        .qa-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: .7rem; }
        .qa-card {
            position: relative; display: flex; flex-direction: column; background: #fff;
            border: 1px solid #e6eef6; border-radius: .7rem; overflow: hidden;
            box-shadow: 0 1px 2px rgba(27, 42, 107, .04); transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
        }
        .qa-card::before { content: ""; height: 3px; background: linear-gradient(90deg, #1B2A6B, #2A7FC0, #3AA6D8); }
        .qa-card:hover { transform: translateY(-3px); box-shadow: 0 10px 24px rgba(42, 127, 192, .14); border-color: #cfe3f3; }
        .qa-main { display: flex; align-items: center; gap: .6rem; padding: .6rem .8rem; color: inherit; text-decoration: none; flex: 1; }
        .qa-icon { flex: none; display: grid; place-items: center; width: 2.4rem; height: 2.4rem; border-radius: .6rem; background: #eef6fc; color: #2A7FC0; }
        .qa-text { display: flex; flex-direction: column; gap: .2rem; min-width: 0; flex: 1; }
        .qa-title { font-weight: 700; font-size: .92rem; color: #1B2A6B; }
        .qa-desc { font-size: .72rem; color: #6E6E6E; line-height: 1.3; }
        .qa-count { font-size: 1.1rem; font-weight: 700; color: #2A7FC0; }
        .qa-add { display: block; padding: .3rem .8rem; border-top: 1px solid #f0f4f8; font-size: .75rem; color: #2A7FC0; text-decoration: none; background: #fafcfe; }
        .qa-add:hover { background: #eef6fc; }
        .dark .qa-card { background: rgb(17 24 39); border-color: rgb(55 65 81); }
        .dark .qa-title, .dark .qa-section-title { color: #e5edf7; }
        .dark .qa-section-head { border-color: rgb(55 65 81); }
        .dark .qa-icon, .dark .qa-add { background: rgb(31 41 55); }
    </style>
</x-filament-widgets::widget>
