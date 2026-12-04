{{--
    أزرار ثابتة في بداية الشريط العلوي: "رجوع" إلى الشاشة أو السجل السابق، و"لوحة التحكم".
    القائمة الجانبية مخفية في كل الصفحات (navigation(false) في AdminPanelProvider)، فهذان الزران طريق العودة الدائم.
    "رجوع" يعيدك إلى نفس الصفحة التي جئت منها (الأمر، الحساب، الزبون، القائمة...) كما تركتها؛ وإن لم تكن هناك صفحة سابقة
    في النظام يذهب إلى لوحة التحكم.
--}}
@php
    $dashboardUrl = filament()->getUrl();
    $onDashboard = request()->routeIs('filament.admin.pages.dashboard');
@endphp
<div class="fi-dashboard-home-btn" style="margin-inline-end: 1rem; display: flex; gap: .5rem;">
    @unless ($onDashboard)
        <x-filament::button
            tag="button"
            type="button"
            icon="heroicon-o-arrow-right"
            color="gray"
            title="الرجوع إلى الصفحة السابقة"
            style="white-space: nowrap;"
            x-data
            x-on:click="
                try {
                    if (document.referrer && new URL(document.referrer).origin === window.location.origin && history.length > 1) { history.back(); return; }
                } catch (e) {}
                window.location.href = @js($dashboardUrl);
            "
        >
            رجوع
        </x-filament::button>
    @endunless

    <x-filament::button
        tag="a"
        :href="$dashboardUrl"
        icon="heroicon-o-home"
        :color="$onDashboard ? 'gray' : 'primary'"
        :outlined="$onDashboard"
        title="الرجوع إلى لوحة التحكم"
        style="white-space: nowrap;"
    >
        لوحة التحكم
    </x-filament::button>
</div>
