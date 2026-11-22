<?php

namespace App\Providers\Filament;

use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use BezhanSalleh\FilamentShield\Support\Role;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

use App\Models\MaintenanceRecordServiceType;
use App\Models\MaintenanceRecordPart;
use App\Observers\MaintenanceRecordServiceObserver;
use App\Observers\MaintenanceRecordPartObserver;
use App\Filament\Pages\FinancialReport;
use Filament\Facades\Filament;



class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // ألوان هوية أقساط السيارات (من الشعار): أزرق أساسي، أزرق سماوي، أزرق داكن، ورمادي
            ->colors([
                'primary' => Color::hex('#2A7FC0'),
                'info' => Color::hex('#3AA6D8'),
                'gray' => Color::Slate,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->brandName('أقساط السيارات - مركز الصيانة')
            ->brandLogo(asset('images/logo-cropped.png'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('images/logo-cropped.png'))
            // واجهة يغلب عليها البياض والمساحات
            ->renderHook(
                \Filament\View\PanelsRenderHook::HEAD_END,
                fn(): string => view('filament.light-ui')->render(),
            )
            ->sidebarCollapsibleOnDesktop()

            ->theme(asset('css/filament/admin/theme.css'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                \App\Filament\Widgets\QuickAccessCards::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                // أسماء الصلاحيات والأقسام في شاشة الأدوار بالعربية بدل الأسماء البرمجية
                FilamentShieldPlugin::make()->localizePermissionLabels(),
            ]);
    }



    public function boot(): void
    {
        MaintenanceRecordServiceType::observe(MaintenanceRecordServiceObserver::class);
        MaintenanceRecordPart::observe(MaintenanceRecordPartObserver::class);
         Filament::registerPages([
        FinancialReport::class,
    ]);
    }

}
