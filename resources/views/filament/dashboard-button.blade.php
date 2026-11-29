{{--
    زر ثابت للرجوع إلى لوحة التحكم. القائمة الجانبية مخفية في كل الصفحات (navigation(false) في AdminPanelProvider)،
    فهذا الزر هو طريق العودة الدائم. يظهر في بداية الشريط العلوي (يمين الشاشة في RTL)، والشريط العلوي ثابت عند التمرير.
--}}
@php
    $dashboardUrl = filament()->getUrl();
    $onDashboard = request()->routeIs('filament.admin.pages.dashboard');
@endphp
<div class="fi-dashboard-home-btn" style="margin-inline-end: 1rem;">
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
