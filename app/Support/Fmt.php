<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * تنسيق موحد للعرض والطباعة:
 * - التاريخ بصيغة yyyy/MM/dd في كل الواجهات والمطبوعات
 * - المبالغ بثلاث خانات عشرية (الدينار الليبي = 1000 درهم)
 * - التفقيط بالعربية بالدينار الليبي والدرهم (الدينار = 1000 درهم)
 */
class Fmt
{
    public const DATE = 'Y/m/d';

    public const DATETIME = 'Y/m/d H:i';

    /** عدد الخانات العشرية المعتمد في كل الأرقام المالية */
    public const DECIMALS = 3;

    public static function date($value): string
    {
        if (blank($value)) {
            return '-';
        }

        try {
            return Carbon::parse($value)->format(self::DATE);
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    public static function dateTime($value): string
    {
        if (blank($value)) {
            return '-';
        }

        try {
            return Carbon::parse($value)->format(self::DATETIME);
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    public static function money($value): string
    {
        return number_format((float) $value, self::DECIMALS);
    }

    /**
     * التفقيط: الدنانير كتابة والدراهم بالأرقام، وتبدأ الجملة بـ«فقط» وتنتهي بـ«لا غير».
     * 1250.5   ← «فقط ألف ومائتان وخمسون دينارا و 500 درهم لا غير»
     * 300      ← «فقط ثلاثمائة دينار لا غير»
     * 0.75     ← «فقط 750 درهم لا غير»
     */
    public static function tafqeet($amount): string
    {
        $amount = round((float) $amount, self::DECIMALS);
        $dinars = (int) floor($amount);
        $dirhams = (int) round(($amount - $dinars) * 1000);
        if ($dirhams === 1000) {
            $dinars++;
            $dirhams = 0;
        }

        $parts = [];
        if ($dinars > 0 || $dirhams === 0) {
            $parts[] = self::countNoun($dinars, 'دينار', 'ديناران', 'دنانير', 'دينارا');
        }
        if ($dirhams > 0) {
            $parts[] = $dirhams . ' درهم';
        }

        return 'فقط ' . implode(' و ', $parts) . ' لا غير';
    }

    /** العدد مع المعدود بصيغته الصحيحة (مفرد، مثنى، جمع 3-10، تمييز منصوب 11-99) */
    protected static function countNoun(int $n, string $one, string $two, string $plural, string $accusative): string
    {
        if ($n === 0) {
            return 'صفر ' . $one;
        }
        if ($n === 1) {
            return $one . ' واحد';
        }
        if ($n === 2) {
            return $two;
        }

        $words = self::words($n);
        $lastTwo = $n % 100;

        if ($lastTwo >= 3 && $lastTwo <= 10) {
            return $words . ' ' . $plural;
        }
        if ($lastTwo >= 11 && $lastTwo <= 99) {
            return $words . ' ' . $accusative;
        }

        // 100، 1000، 1000000... (أو ما ينتهي بـ 00/01/02) يأتي المعدود مفردا مجرورا
        return $words . ' ' . $one;
    }

    public static function words(int $n): string
    {
        if ($n === 0) {
            return 'صفر';
        }

        $scales = [
            1000000000 => ['مليار', 'ملياران', 'مليارات'],
            1000000 => ['مليون', 'مليونان', 'ملايين'],
            1000 => ['ألف', 'ألفان', 'آلاف'],
        ];

        $parts = [];
        foreach ($scales as $value => [$single, $dual, $plural]) {
            $count = intdiv($n, $value);
            $n %= $value;
            if ($count === 0) {
                continue;
            }
            if ($count === 1) {
                $parts[] = $single;
            } elseif ($count === 2) {
                $parts[] = $dual;
            } elseif ($count <= 10) {
                $parts[] = self::belowThousand($count) . ' ' . $plural;
            } elseif ($count % 100 >= 11) {
                $parts[] = self::belowThousand($count) . ' ' . $single . 'ا';
            } else {
                $parts[] = self::belowThousand($count) . ' ' . $single;
            }
        }

        if ($n > 0) {
            $parts[] = self::belowThousand($n);
        }

        return implode(' و', $parts);
    }

    protected static function belowThousand(int $n): string
    {
        $ones = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة',
            'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
        $tens = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
        $hundreds = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];

        $parts = [];
        if ($n >= 100) {
            $parts[] = $hundreds[intdiv($n, 100)];
            $n %= 100;
        }
        if ($n > 0) {
            if ($n < 20) {
                $parts[] = $ones[$n];
            } else {
                $unit = $n % 10;
                $parts[] = $unit ? $ones[$unit] . ' و' . $tens[intdiv($n, 10)] : $tens[intdiv($n, 10)];
            }
        }

        return implode(' و', $parts);
    }
}
