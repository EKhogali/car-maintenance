<?php

namespace App\Filament\Actions;

use Filament\Actions\Action;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * زر "تصدير Excel / CSV" لأي صفحة فيها جدول: يصدّر كل الصفوف المطابقة للبحث والفلاتر والترتيب الحالي
 * (وليس الصفحة الظاهرة فقط)، بالأعمدة الظاهرة وبنفس العناوين والتنسيق المعروض.
 * الملف CSV بترميز UTF-8 مع BOM فيفتح مباشرة في Excel بالعربية.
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

        $this->label('تصدير Excel / CSV')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->outlined()
            ->action(fn(HasTable $livewire) => static::download($livewire));
    }

    public static function download(HasTable $livewire, ?string $filename = null): StreamedResponse
    {
        $table = $livewire->getTable();

        /** @var Column[] $columns */
        $columns = collect($table->getVisibleColumns())
            ->reject(fn(Column $c) => $c instanceof ImageColumn)
            ->values()
            ->all();

        $query = $livewire->getFilteredSortedTableQuery();

        $filename ??= Str::slug((string) ($table->getPluralModelLabel() ?: 'export'), '_', 'ar') . '_' . now()->format('Y_m_d_His') . '.csv';

        return response()->streamDownload(function () use ($columns, $query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: ليقرأ Excel العربية صحيحة

            fputcsv($out, array_map(fn(Column $c) => static::clean($c->getLabel()), $columns));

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
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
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
