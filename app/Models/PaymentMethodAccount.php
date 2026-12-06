<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * الحساب التحليلي لطريقة دفع (نقدي، صك، حوالة، بطاقة).
 * الحركة تأتي من خانة طريقة الدفع في الإيصالات غير الملغاة: القبض مدين (يزيد الرصيد) والصرف دائن (ينقصه).
 * الرصيد الافتتاحي يُدخل مرة واحدة بتاريخه، والحركات تُحسب من بعد هذا التاريخ.
 */
class PaymentMethodAccount extends Model
{
    protected $fillable = ['method', 'name', 'opening_balance', 'opening_date'];

    protected $casts = [
        'opening_balance' => 'decimal:3',
        'opening_date' => 'date',
    ];

    public function label(): string
    {
        return Treasury::PAYMENT_SPLIT[$this->method] ?? $this->name;
    }

    /** حركات هذا الحساب (إيصالات غير ملغاة فيها مبلغ بهذه الطريقة)، من بعد تاريخ الرصيد الافتتاحي */
    public function movements(): Builder
    {
        return Treasury::query()
            ->counted(Treasury::$includeDraftsInReports)
            ->where($this->method, '>', 0)
            ->when($this->opening_date, fn($q, $d) => $q->whereDate('transaction_date', '>=', $d));
    }

    /** الرصيد قبل تاريخ معين (الرصيد الافتتاحي + القبض − الصرف قبله) */
    public function balanceBefore(?string $date): float
    {
        $q = $this->movements()->when($date, fn($q) => $q->whereDate('transaction_date', '<', $date));
        $in = (float) (clone $q)->where('type', 'income')->sum($this->method);
        $out = (float) (clone $q)->where('type', 'expense')->sum($this->method);

        // إن كان التاريخ المطلوب قبل تاريخ الرصيد الافتتاحي فلا يُحسب الافتتاحي
        $opening = ($date && $this->opening_date && Carbon::parse($date)->lt($this->opening_date)) ? 0 : (float) $this->opening_balance;

        return $opening + $in - $out;
    }

    public function currentBalance(): float
    {
        return $this->balanceBefore(null);
    }
}
