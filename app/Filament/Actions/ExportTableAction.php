<?php

namespace App\Filament\Actions;

use App\Support\XlsxExport;
use Filament\Actions\Action;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Contracts\HasTable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * زر "تصدير Excel" لأي صفحة فيها جدول: ملف ‎.xlsx‎ بكل الصفوف المطابقة للبحث والفلاتر والترتيب الحالي
 * (وليس الصفحة الظاهرة فقط)، بالأعمدة الظاهرة وبنفس العناوين والتنسيق المعروض، والمبالغ أرقاما.
 */
class ExportTableAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'export_table';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('تصدير Excel')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->outlined()
            ->action(fn(HasTable $livewire) => static::download($livewire));
    }

    public static function download(HasTable $livewire, ?string $filename = null): BinaryFileResponse
    {
        $table = $livewire->getTable();

        /** @var Column[] $columns */
        $columns = collect($table->getVisibleColumns())
            ->reject(fn(Column $c) => $c instanceof ImageColumn)
            ->values()
            ->all();

        $query = $livewire->getFilteredSortedTableQuery();

        \App\Support\ActivityLogger::log('export', 'تصدير Excel: ' . ((string) ($table->getPluralModelLabel() ?: 'جدول')), null, [], array_filter(['البحث' => method_exists($livewire, 'getTableSearch') ? $livewire->getTableSearch() : null]));

        $rows = (function () use ($columns, $query) {
            foreach ($query->lazy(500) as $record) {
                $row = [];
                foreach ($columns as $column) {
                    $column->record($record);
                    try {
                        $state = $column->getState();
                        $value = is_iterable($state)
                            ? collect($state)->map(fn($s) => $column->formatState($s))->implode('، ')
                            : $column->formatState($state);
                    } catch (\Throwable) {
                        $value = '';
                    }
                    $row[] = static::clean($value);
                }
                yield $row;
            }
        })();

        $title = (string) ($table->getPluralModelLabel() ?: 'تصدير');

        return XlsxExport::download(
            $filename ?? ($title . ' ' . now()->format('Y-m-d His')),
            array_map(fn(Column $c) => static::clean($c->getLabel()), $columns),
            $rows,
        );
    }

    protected static function clean($value): string
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if ($value instanceof \Illuminate\Contracts\Support\Htmlable) {
            $value = $value->toHtml();
        }
        if (is_object($value) && method_exists($value, '__toString')) {
            $value = (string) $value;
        }
        if (!is_scalar($value) && $value !== null) {
            return '';
        }

        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
