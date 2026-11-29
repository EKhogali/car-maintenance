<?php

namespace App\Filament\Pages;

use App\Filament\Actions\PagePrintAction;
use Filament\Pages\Page;

/** دليل المستخدم: شرح مختصر لكل شاشة وسير العمل اليومي، متاح لكل المستخدمين وقابل للطباعة */
class UserGuide extends Page
{
    protected static string $view = 'filament.pages.user-guide';

    protected static ?string $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?int $navigationSort = 99;

    protected static ?string $title = 'دليل المستخدم';

    protected static ?string $slug = 'user-guide';

    public static function getNavigationLabel(): string
    {
        return 'دليل المستخدم';
    }

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    protected function getHeaderActions(): array
    {
        return [
            PagePrintAction::make('print_guide')
                ->label('طباعة الدليل')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->savePdf()
                ->filename('user-guide')
                ->content(fn() => view('reports.user-guide', ['print' => true])),
        ];
    }
}
