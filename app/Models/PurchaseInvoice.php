<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * فاتورة مشتريات من مورد: بنود (قطع بسعر التكلفة) قد لا تكون مربوطة بأمر صيانة بعد؛
 * يُدرج البند لاحقا في أمر صيانة مفتوح، ويُدفع للمورد من الفاتورة نفسها أو من داخل الأمر.
 */
class PurchaseInvoice extends Model
{
    protected $fillable = ['supplier_id', 'invoice_date', 'reference', 'note', 'created_by'];

    protected $casts = ['invoice_date' => 'date'];

    protected static function booted(): void
    {
        static::creating(fn(self $i) => $i->created_by ??= auth()->id());
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines()
    {
        return $this->hasMany(PurchaseInvoiceLine::class);
    }

    public function payments()
    {
        return $this->hasMany(Treasury::class);
    }

    /** إجمالي الفاتورة (بسعر التكلفة) */
    public function total(): float
    {
        return round((float) $this->lines()->get()->sum(fn($l) => $l->total()), 3);
    }

    /** المدفوع للمورد من هذه الفاتورة = تكلفة بنودها المدفوعة */
    public function paidTotal(): float
    {
        return round((float) $this->lines()->with('orderPart.supplierReceipt', 'supplierReceipt')->get()
            ->filter(fn($l) => $l->isPaid())->sum(fn($l) => $l->total()), 3);
    }

    public function remaining(): float
    {
        return round($this->total() - $this->paidTotal(), 3);
    }

    /** رقم الفاتورة للعرض */
    public function label(): string
    {
        return 'فاتورة مشتريات #' . $this->id . ($this->reference ? ' (' . $this->reference . ')' : '');
    }
}
