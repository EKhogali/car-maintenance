<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** بند في فاتورة مشتريات. يصير مربوطا بأمر صيانة عند إدراجه فيه (maintenance_record_part_id). */
class PurchaseInvoiceLine extends Model
{
    protected $fillable = ['purchase_invoice_id', 'part_id', 'quantity', 'cost_price', 'maintenance_record_part_id', 'supplier_receipt_id'];

    public function invoice()
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function part()
    {
        return $this->belongsTo(Part::class);
    }

    /** سطر القطعة في أمر الصيانة الذي استُهلك فيه البند */
    public function orderPart()
    {
        return $this->belongsTo(MaintenanceRecordPart::class, 'maintenance_record_part_id');
    }

    public function supplierReceipt()
    {
        return $this->belongsTo(Treasury::class, 'supplier_receipt_id');
    }

    public function total(): float
    {
        return round((float) $this->quantity * (float) $this->cost_price, 3);
    }

    public function isAssigned(): bool
    {
        return $this->maintenance_record_part_id !== null && $this->orderPart !== null;
    }

    /** مدفوع للمورد: بإذن صرف على البند نفسه أو على سطره في أمر الصيانة (غير ملغى في الحالتين) */
    public function isPaid(): bool
    {
        if ($this->supplier_receipt_id && $this->supplierReceipt && ! $this->supplierReceipt->isCancelled()) {
            return true;
        }

        return (bool) $this->orderPart?->isPaidToSupplier();
    }

    /** بنود لم تُدفع بعد */
    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(fn($a) => $a->whereNull('supplier_receipt_id')
                ->orWhereHas('supplierReceipt', fn($r) => $r->where('status', Treasury::STATUS_CANCELLED)));
        })->where(function (Builder $q) {
            $q->whereNull('maintenance_record_part_id')
                ->orWhereDoesntHave('orderPart', fn($p) => $p->whereNotNull('supplier_receipt_id')
                    ->whereHas('supplierReceipt', fn($r) => $r->where('status', '!=', Treasury::STATUS_CANCELLED)));
        });
    }

    /** بنود غير مدرجة في أي أمر صيانة */
    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('maintenance_record_part_id');
    }

    /** يُعلَّم البند (وسطره في الأمر إن وُجد) مدفوعا بهذا الإذن */
    public function markPaid(Treasury $receipt): void
    {
        $this->forceFill(['supplier_receipt_id' => $receipt->id])->save();
        if ($this->orderPart) {
            $this->orderPart->forceFill(['supplier_receipt_id' => $receipt->id])->save();
        }
    }
}
