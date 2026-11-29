<?php

namespace App\Filament\Actions;

use App\Filament\Actions\Concerns\RendersPrintContentLazily;
use Torgodly\Html2Media\Actions\Html2MediaAction;

/** زر طباعة في رأس الصفحات: المحتوى يُرسم عند فتح المعاينة فقط */
class PagePrintAction extends Html2MediaAction
{
    use RendersPrintContentLazily;
}
