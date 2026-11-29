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
            'income' => $query->where('type', self::TYPE_REVENUE),
            'expense' => $query->where(fn(Builder $q) => $q->whereNull('type')->orWhere('type', '!=', self::TYPE_REVENUE)),
            default => $query,
        };
    }

    public function treasuries()
    {
        return $this->hasMany(Treasury::class);
    }

    /**
     * طبيعة الحساب: الإيراد والخصوم وحقوق الملكية دائنة (يزيد رصيدها بإيصالات القبض)،
     * والمصروف والأصول وغير المحدد مدينة (يزيد رصيدها بإيصالات الصرف).
     */
    public function isCreditNature(): bool
    {
        return in_array($this->type, [self::TYPE_REVENUE, 'liability', 'equity'], true);
    }

    /** حركات الحساب: الإيصالات غير الملغاة، من تاريخ الرصيد الافتتاحي فما بعد */
    public function movements(): Builder
    {
        return Treasury::query()
            ->effective()
            ->where('account_id', $this->id)
            ->when($this->opening_date, fn($q, $d) => $q->whereDate('transaction_date', '>=', $d));
    }

    /** الرصيد قبل تاريخ معين = الرصيد الافتتاحي + أثر الحركات قبله (بلا تاريخ = الرصيد الحالي) */
    public function balanceBefore(?string $date): float
    {
        $q = $this->movements()->when($date, fn($q) => $q->whereDate('transaction_date', '<', $date));
        $income = (float) (clone $q)->where('type', 'income')->sum('amount');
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
