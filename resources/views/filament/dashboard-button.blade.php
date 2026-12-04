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
        <button
            type="button"
            class="fi-btn fi-btn-color-gray fi-color-gray fi-size-md"
            title="الرجوع إلى الصفحة السابقة"
            data-home="{{ $dashboardUrl }}"
            style="white-space: nowrap; display: inline-flex; align-items: center; gap: .4rem; padding: .5rem .9rem; border-radius: .5rem; border: 1px solid #cbd5e1; background: #fff; font-weight: 600; cursor: pointer;"
            onclick="(function (btn) { var ok = false; try { ok = document.referrer && new URL(document.referrer).origin === window.location.origin && window.history.length > 1; } catch (e) {} if (ok) { window.history.back(); } else { window.location.href = btn.getAttribute('data-home'); } })(this)"
        >
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width: 1.1rem; height: 1.1rem;" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
            رجوع
        </button>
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
