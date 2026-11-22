<?php

namespace App\Filament\Actions;

use Closure;
use Filament\Actions\Action;
use Torgodly\Html2Media\Actions\Html2MediaAction;

/**
 * نسخة أزرار رأس الصفحة من TrackedHtml2MediaAction: لكنه يستدعي onPrint() عند الضغط الفعلي على "طباعة" أو "حفظ PDF".
 * (لا نعتمد على content() لأن المكتبة ترسم المحتوى مع كل صف في الجدول.)
 */
class TrackedPageHtml2MediaAction extends Html2MediaAction
{
    use Concerns\RendersPrintContentLazily;

    protected ?Closure $onPrint = null;

    public function onPrint(?Closure $callback): static
    {
        $this->onPrint = $callback;

        return $this;
    }

    protected function runOnPrint($record): void
    {
        if ($this->onPrint) {
            $this->evaluate($this->onPrint, ['record' => $record]);
        }
    }

    public function savePdfAction(): Action
    {
        $action = parent::savePdfAction();
        $original = fn($record, $livewire) => $livewire->dispatch('triggerPrint', ...$this->callDispatchOptions('savePdf'));

        return $action->action(function ($record, $livewire) use ($original) {
            $this->runOnPrint($record);
            $original($record, $livewire);
        });
    }

    public function printAction(): Action
    {
        $action = parent::printAction();
        $original = fn($record, $livewire) => $livewire->dispatch('triggerPrint', ...$this->callDispatchOptions('print'));

        return $action->action(function ($record, $livewire) use ($original) {
            $this->runOnPrint($record);
            $original($record, $livewire);
        });
    }

    /** getDispatchOptions() في المكتبة private، فنستدعيها عبر Closure مربوطة بنطاق الصنف الأب */
    protected function callDispatchOptions(?string $action): array
    {
        $fn = function (?string $action) {
            return $this->getDispatchOptions($action);
        };

        return Closure::bind($fn, $this, Html2MediaAction::class)($action);
    }
}
