<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Account extends Model
{
    /** @use HasFactory<\Database\Factories\AccountFactory> */
    use HasFactory;

    public const TYPE_REVENUE = 'revenue';
    public const TYPE_EXPENSE = 'expense';

    protected $fillable = ['name', 'type', 'opening_balance', 'opening_date', 'description'];

    protected $casts = [
        'opening_balance' => 'decimal:3',
        'opening_date' => 'date',
    ];

    /** أنواع الحسابات في دليل الحسابات */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_REVENUE => 'إيراد',
            self::TYPE_EXPENSE => 'مصروف',
            'asset' => 'أصول',
            'liability' => 'خصوم',
            'equity' => 'حقوق ملكية',
        ];
    }

    /** الحسابات المسموحة لكل نوع إيصال: القبض = حسابات الإيراد فقط، والصرف = كل ما ليس إيرادا */
    public function scopeForReceipt(Builder $query, ?string $receiptType): Builder
    {
        return match ($receiptType) {
            // أمر القبض: حسابات الإيراد، والحساب الوسيط (للإيصالات التي تنتظر ربط المراجع)
            'income' => $query->where(fn(Builder $q) => $q->where('type', self::TYPE_REVENUE)
                ->when(Setting::intermediateAccountId(), fn($qq, $id) => $qq->orWhere('id', $id))),
            'expense' => $query->where(fn(Builder $q) => $q->whereNull('type')->orWhere('type', '!=', self::TYPE_REVENUE)),
            default => $query,
        };
    }

    public function treasuries()
    {
        return $this->hasMany(Treasury::class);
    }

    /**
     * طبيعة الحساب: الإيراد والخصوم وحقوق الملكية دائنة (يزيد رصيدها بأوامر القبض)،
     * والمصروف والأصول وغير المحدد مدينة (يزيد رصيدها بأذونات الصرف).
     */
    public function isCreditNature(): bool
    {
        return in_array($this->type, [self::TYPE_REVENUE, 'liability', 'equity'], true);
    }

    /** حركات الحساب: الإيصالات غير الملغاة، من تاريخ الرصيد الافتتاحي فما بعد */
    public function movements(): Builder
    {
        return Treasury::query()
            ->counted(Treasury::$includeDraftsInReports)
            ->where('account_id', $this->id)
            ->when($this->opening_date, fn($q, $d) => $q->whereDate('transaction_date', '>=', $d));
    }

    /** هل هذا هو حساب الخصم المكتسب (الإعدادات العامة)؟ يُحمَّل عليه الخصم الذي يقدمه الموردون على أوامر الصيانة */
    public function isEarnedDiscountAccount(): bool
    {
        return $this->id && (int) $this->id === Setting::earnedDiscountAccountId();
    }

    /** أوامر الصيانة التي فيها خصم مكتسب، من تاريخ الرصيد الافتتاحي فما بعد (لحساب الخصم المكتسب فقط) */
    public function earnedDiscountOrders(): ?Builder
    {
        if (! $this->isEarnedDiscountAccount()) {
            return null;
        }

        return MaintenanceRecord::query()
            ->where('earned_discount', '>', 0)
            ->when($this->opening_date, fn($q, $d) => $q->whereDate('service_date', '>=', $d));
    }

    /** الرصيد قبل تاريخ معين = الرصيد الافتتاحي + أثر الحركات قبله (بلا تاريخ = الرصيد الحالي) */
    public function balanceBefore(?string $date): float
    {
        $q = $this->movements()->when($date, fn($q) => $q->whereDate('transaction_date', '<', $date));
        $income = (float) (clone $q)->where('type', 'income')->sum('amount');
        // الخصم المكتسب إيراد (دائن) على حسابه
        $income += (float) ($this->earnedDiscountOrders()
            ?->when($date, fn($q) => $q->whereDate('service_date', '<', $date))
            ->sum('earned_discount') ?? 0);
        $expense = (float) (clone $q)->where('type', 'expense')->sum('amount');
        $net = $this->isCreditNature() ? $income - $expense : $expense - $income;

        // إن كان التاريخ المطلوب قبل تاريخ الرصيد الافتتاحي فلا يُحسب الافتتاحي
        $opening = ($date && $this->opening_date && Carbon::parse($date)->lt($this->opening_date)) ? 0 : (float) $this->opening_balance;

        return $opening + $net;
    }

    public function currentBalance(): float
    {
        return $this->balanceBefore(null);
    }
}
