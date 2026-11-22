<?php

namespace App\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تصدير ملف Excel حقيقي (‎.xlsx‎) بورقة من اليمين لليسار، والمبالغ أرقاما قابلة للجمع في Excel.
 * يستخدم مكتبة OpenSpout المثبتة أصلا مع Filament (لا حزم جديدة).
 */
class XlsxExport
{
    /**
     * @param  array<int, array<int, mixed>>  $titleRows  أسطر عنوان اختيارية فوق رأس الجدول
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows, array $titleRows = []): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx_');

        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setSheetView((new SheetView())->setRightToLeft(true));

        $bold = (new Style())->setFontBold();

        foreach ($titleRows as $titleRow) {
            $writer->addRow(Row::fromValues(array_map([static::class, 'cell'], $titleRow), $bold));
        }

        $writer->addRow(Row::fromValues(array_map(fn($v) => (string) $v, $header), $bold));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map([static::class, 'cell'], $row)));
        }

        $writer->close();

        $filename = str_ends_with($filename, '.xlsx') ? $filename : $filename . '.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** النص الذي يمثل مبلغا أو عددا ("1,250.00 د.ل" أو "15") يُكتب رقما حتى يمكن جمعه في Excel */
    public static function cell($value): mixed
    {
        if (is_int($value) || is_float($value) || is_null($value)) {
            return $value;
        }

        $value = (string) $value;
        $plain = trim(str_replace([',', 'د.ل', '%'], '', $value));

        if ($plain !== '' && preg_match('/^-?\d+(\.\d+)?$/', $plain) && !preg_match('/^0\d/', $plain) && strlen($plain) <= 15) {
            return str_contains($plain, '.') ? (float) $plain : (int) $plain;
        }

        return $value;
    }
}
