<?php

namespace App\Filament\Actions\Concerns;

use Closure;
use Filament\Actions\MountableAction;
use Illuminate\Contracts\Support\Htmlable;

/**
 * إصلاح بطء الصفحات (خطأ 504): مكتبة Html2Media ترسم محتوى المطبوعة كاملا داخل عنوان الزر،
 * أي لكل صف في الجدول ولكل زر طباعة وأكثر من مرة في الطلب الواحد (صفحة أوامر الصيانة كانت تأخذ أكثر من 60 ثانية).
 * هنا يُرسم المحتوى فقط داخل نافذة المعاينة عند فتحها، وزر "طباعة" في النافذة يطبع منه.
 */
trait RendersPrintContentLazily
{
    protected function setUp(): void
    {
        parent::setUp();

        // الطباعة تعتمد على وجود المحتوى في الصفحة، فالمعاينة مفعلة دائما
        $this->preview();
    }

    public function getLabel(bool|null $getOriginalLabel = false): string|Htmlable|null
    {
        $label = $this->evaluate($this->label) ?? (string) str($this->getName())
            ->before('.')
            ->kebab()
            ->replace(['-', '_'], ' ')
            ->ucfirst();

        return is_string($label) && $this->shouldTranslateLabel ? __($label) : $label;
    }

    public function preview(bool|Closure $preview = true): static
    {
        $this->preview = $preview;
        $this->modalContent(fn(MountableAction $action): ?Htmlable => $action->evaluate($preview)
            ? view('filament.print-preview', [
                'content' => $this->getContent()?->toHtml(),
                'elementId' => $this->getElementId(),
            ])
            : null);

        return $this;
    }
}
