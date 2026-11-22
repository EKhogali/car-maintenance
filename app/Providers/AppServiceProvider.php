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
    }
}
