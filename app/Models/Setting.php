<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** الإعدادات العامة للنظام (مفتاح/قيمة). تُضاف إعدادات جديدة كلما دعت الحاجة. */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    public const PARTS_EXPENSE_ACCOUNT = 'parts_expense_account_id';
    public const EARNED_DISCOUNT_ACCOUNT = 'earned_discount_account_id';
    public const SERVICE_REVENUE_ACCOUNT = 'service_revenue_account_id';
    public const MECHANIC_PAYOUT_ACCOUNT = 'mechanic_payout_account_id';

    public const INTERMEDIATE_ACCOUNT = 'intermediate_account_id';

    /** الحساب الوسيط: تُحمَّل عليه الإيصالات غير المرتبطة بأمر صيانة إلى أن يربطها المراجع المالي */
    public static function intermediateAccountId(): ?int
    {
        $v = static::get(self::INTERMEDIATE_ACCOUNT);

        return $v ? (int) $v : null;
    }

    public const INCOME_SERIAL_START = 'income_serial_start';
    public const EXPENSE_SERIAL_START = 'expense_serial_start';

    /** أول رقم تسلسلي يُمنح لأمر قبض (income) أو إذن صرف (expense) عند اعتماده؛ null = المتابعة من آخر رقم */
    public static function serialStart(string $type): ?int
    {
        $v = static::get($type === 'income' ? self::INCOME_SERIAL_START : self::EXPENSE_SERIAL_START);

        return $v ? (int) $v : null;
    }

    public static function get(string $key, $default = null)
    {
        $all = Cache::rememberForever('settings.all', fn() => static::query()->pluck('value', 'key')->all());

        return $all[$key] ?? $default;
    }

    public static function put(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }

    /** حساب مصروفات قطع الغيار (يُستعمل تلقائيا في الصرف للموردين) */
    public static function partsExpenseAccountId(): ?int
    {
        $v = static::get(self::PARTS_EXPENSE_ACCOUNT);

        return $v ? (int) $v : null;
    }

    /** الحساب الذي يُحمَّل عليه الخصم المكتسب من الموردين */
    public static function earnedDiscountAccountId(): ?int
    {
        $v = static::get(self::EARNED_DISCOUNT_ACCOUNT);

        return $v ? (int) $v : null;
    }

    /** حساب إيرادات الخدمات: يُختار تلقائيا في أمر القبض المضاف من أمر الصيانة */
    public static function serviceRevenueAccountId(): ?int
    {
        $v = static::get(self::SERVICE_REVENUE_ACCOUNT);

        return $v ? (int) $v : null;
    }

    /** حساب صرف مستحقات الفنيين: يُختار تلقائيا في إذن الصرف للفني */
    public static function mechanicPayoutAccountId(): ?int
    {
        $v = static::get(self::MECHANIC_PAYOUT_ACCOUNT);

        return $v ? (int) $v : null;
    }
}
