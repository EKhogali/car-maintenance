<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // النظام عربي بالكامل بغض النظر عن APP_LOCALE في ملف .env (المحلي أو الخادم)
        app()->setLocale('ar');

        // شاشة الأدوار: لا تعرض المسار البرمجي للنموذج (App\Models\...) تحت اسم كل قسم
        config(['filament-shield.shield_resource.show_model_path' => false]);
        \Carbon\Carbon::setLocale('ar');

        // الحقول والأعمدة التي لا تحمل عنوانا صريحا تُترجم عناوينها التلقائية (Name، Created at…) من lang/ar.json
        \Filament\Forms\Components\Field::configureUsing(fn($c) => $c->translateLabel());
        \Filament\Tables\Columns\Column::configureUsing(fn($c) => $c->translateLabel());
        \Filament\Tables\Filters\BaseFilter::configureUsing(fn($c) => $c->translateLabel());

        // صيغة التاريخ الموحدة yyyy/MM/dd في كل الجداول والحقول والعروض (والمطبوعات عبر App\Support\Fmt)
        \Filament\Tables\Table::$defaultDateDisplayFormat = \App\Support\Fmt::DATE;
        \Filament\Tables\Table::$defaultDateTimeDisplayFormat = \App\Support\Fmt::DATETIME;
        \Filament\Infolists\Infolist::$defaultDateDisplayFormat = \App\Support\Fmt::DATE;
        \Filament\Infolists\Infolist::$defaultDateTimeDisplayFormat = \App\Support\Fmt::DATETIME;
        \Filament\Forms\Components\DateTimePicker::$defaultDateDisplayFormat = \App\Support\Fmt::DATE;
        \Filament\Forms\Components\DateTimePicker::$defaultDateTimeDisplayFormat = \App\Support\Fmt::DATETIME;
        \Filament\Forms\Components\DateTimePicker::$defaultDateTimeWithSecondsDisplayFormat = \App\Support\Fmt::DATETIME . ':s';
        // منتقي التاريخ غير الأصلي يعرض الصيغة الموحدة (منتقي المتصفح يتبع لغة الجهاز)
        \Filament\Forms\Components\DateTimePicker::configureUsing(fn($c) => $c->native(false));
    }
}
