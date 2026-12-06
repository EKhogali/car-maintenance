<?php

namespace App\Support;

use App\Models\Part;
use App\Models\ServiceCategory;
use App\Models\ServiceType;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تصدير قائمة القطع أو الخدمات الكاملة إلى Excel لتعديلها، ثم استيرادها من جديد:
 * الصف الذي فيه "الرقم" يُحدَّث، والصف بلا رقم يُضاف جديدا، ولا يُحذف شيء أبدا.
 */
class MasterDataSheet
{
    public const PARTS = ['الرقم', 'اسم القطعة', 'الرمز', 'السعر'];
    public const SERVICES = ['الرقم', 'اسم الخدمة', 'التصنيف', 'الوصف', 'السعر'];

    public static function exportParts(): BinaryFileResponse
    {
        $rows = Part::query()->orderBy('id')->get()->map(fn($p) => [$p->id, $p->name, $p->code, (float) $p->price]);

        return XlsxExport::download('قطع الغيار ' . now()->format('Y-m-d His'), static::PARTS, $rows);
    }

    public static function exportServices(): BinaryFileResponse
    {
        $rows = ServiceType::query()->with('category')->orderBy('id')->get()
            ->map(fn($s) => [$s->id, $s->name, $s->category?->name, $s->description, (float) $s->price]);

        return XlsxExport::download('الخدمات ' . now()->format('Y-m-d His'), static::SERVICES, $rows);
    }

    /** @return array{created:int, updated:int, unchanged:int, errors:array<int,string>} */
    public static function import(string $path, string $kind): array
    {
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];

        $reader = new Reader();
        $reader->open($path);
        $line = 0;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $line++;
                $c = array_map(fn($v) => is_string($v) ? trim($v) : $v, $row->toArray());
                // سطر العناوين
                if ($line === 1 && in_array((string) ($c[0] ?? ''), ['الرقم', 'id', 'ID'], true)) {
                    continue;
                }
                if (! array_filter($c, fn($v) => $v !== null && $v !== '')) {
                    continue;
                }
                try {
                    $kind === 'parts' ? static::importPart($c, $result) : static::importService($c, $result);
                } catch (\Throwable $e) {
                    $result['errors'][] = "السطر {$line}: " . mb_substr($e->getMessage(), 0, 120);
                }
            }
            break; // الورقة الأولى فقط
        }
        $reader->close();

        return $result;
    }

    private static function price($v): float
    {
        $s = trim(str_replace([',', 'د.ل'], '', (string) $v));
        if ($s === '' || ! is_numeric($s) || (float) $s < 0) {
            throw new \InvalidArgumentException('السعر غير صالح: «' . $v . '»');
        }

        return round((float) $s, 3);
    }

    private static function importPart(array $c, array &$r): void
    {
        [$id, $name, $code, $price] = [$c[0] ?? null, (string) ($c[1] ?? ''), $c[2] ?? null, $c[3] ?? 0];
        if ($name === '') {
            throw new \InvalidArgumentException('اسم القطعة فارغ');
        }
        $data = ['name' => $name, 'code' => filled($code) ? (string) $code : null, 'price' => static::price($price)];

        if (is_numeric($id) && $part = Part::find((int) $id)) {
            $same = $part->name === $data['name'] && (string) ($part->code ?? '') === (string) ($data['code'] ?? '') && abs((float) $part->price - $data['price']) < 0.0005;
            if ($same) {
                $r['unchanged']++;
            } else {
                $part->fill($data)->save();
                $r['updated']++;
            }

            return;
        }
        if (is_numeric($id)) {
            throw new \InvalidArgumentException("لا توجد قطعة بالرقم {$id}");
        }
        Part::create($data);
        $r['created']++;
    }

    private static function importService(array $c, array &$r): void
    {
        [$id, $name, $cat, $desc, $price] = [$c[0] ?? null, (string) ($c[1] ?? ''), $c[2] ?? null, $c[3] ?? null, $c[4] ?? 0];
        if ($name === '') {
            throw new \InvalidArgumentException('اسم الخدمة فارغ');
        }
        $data = ['name' => $name, 'description' => filled($desc) ? (string) $desc : null, 'price' => static::price($price)];
        $categoryId = filled($cat) ? ServiceCategory::firstOrCreate(['name' => (string) $cat])->id : null;

        if (is_numeric($id) && $svc = ServiceType::find((int) $id)) {
            $same = $svc->name === $data['name'] && (string) ($svc->description ?? '') === (string) ($data['description'] ?? '')
                && abs((float) $svc->price - $data['price']) < 0.0005 && (int) $svc->service_category_id === (int) $categoryId;
            if ($same) {
                $r['unchanged']++;
            } else {
                $svc->fill($data);
                $svc->service_category_id = $categoryId;
                $svc->save();
                $r['updated']++;
            }

            return;
        }
        if (is_numeric($id)) {
            throw new \InvalidArgumentException("لا توجد خدمة بالرقم {$id}");
        }
        $svc = new ServiceType($data);
        $svc->service_category_id = $categoryId;
        $svc->save();
        $r['created']++;
    }
}
