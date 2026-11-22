<?php

namespace App\Filament\Actions;

use App\Filament\Actions\Concerns\RendersPrintContentLazily;
use Torgodly\Html2Media\Tables\Actions\Html2MediaAction;

/** زر طباعة في الجداول: نفس Html2MediaAction لكن المحتوى يُرسم عند فتح المعاينة فقط */
class PrintAction extends Html2MediaAction
{
    use RendersPrintContentLazily;
}
