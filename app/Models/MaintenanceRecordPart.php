<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class MaintenanceRecordPart extends Model
{
    use HasFactory;

    protected $fillable = [
        'maintenance_record_id',
        'part_id',
        'supplier_id',  // المورد الذي اشتُريت منه القطعة
        'supplier_receipt_id', // إذن الصرف الذي دُفع به ثمنها للمورد
        'purchase_invoice_line_id', // بند فاتورة المشتريات التي جاءت منه القطعة (إن وُجد)
        'part_name',
        'quantity',
        'cost_price',   // سعر التكلفة (فاتورة الشراء) - داخلي فقط، لا يظهر في المطبوعات
        'markup',       // قيمة الزيادة على الوحدة (أتعاب الشراء)
        'unit_price',   // السعر للزبون = التكلفة + الزيادة
    ];

    protected static function booted(): void
    {
        // إزالة سطر القطعة من الأمر تعيد بند فاتورة المشتريات "غير مدرج" ليُدرج في أمر آخر
        static::deleting(function (self $usage) {
            PurchaseInvoiceLine::where('maintenance_record_part_id', $usage->id)->update(['maintenance_record_part_id' => null]);
        });

        // السعر للزبون يُحسب دائما من التكلفة والزيادة متى وُجدت التكلفة
        static::saving(function (self $usage) {
            if ($usage->cost_price !== null && $usage->cost_price !== '') {
                $usage->markup = $usage->markup ?: 0;
                $usage->unit_price = round((float) $usage->cost_price + (float) $usage->markup, 3);
            }
        });
    }

    public function maintenanceRecord()
    {
        return $this->belongsTo(MaintenanceRecord::class);
    }

    public function invoiceLine()
    {
        return $this->belongsTo(PurchaseInvoiceLine::class, 'purchase_invoice_line_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function part()
    {
        return $this->belongsTo(Part::class);
    }

    /** إذن الصرف الذي دُفع به ثمن هذه القطعة للمورد */
    public function supplierReceipt()
    {
        return $this->belongsTo(Treasury::class, 'supplier_receipt_id');
    }

    /** مدفوع ثمنها للمورد = مرتبطة بإذن صرف غير ملغى */
    public function isPaidToSupplier(): bool
    {
        return $this->supplier_receipt_id !== null
            && $this->supplierReceipt
            && $this->supplierReceipt->status !== Treasury::STATUS_CANCELLED;
    }

    /** القطع غير المدفوعة للمورد (بلا إيصال، أو إيصالها ملغى) */
    public function scopeUnpaidToSupplier($query)
    {
        return $query->where(fn($q) => $q->whereNull('supplier_receipt_id')
            ->orWhereHas('supplierReceipt', fn($r) => $r->where('status', Treasury::STATUS_CANCELLED)));
    }

    /** تكلفة السطر = سعر التكلفة × الكمية */
    public function costTotal(): float
    {
        return round((float) $this->quantity * (float) ($this->cost_price ?? $this->unit_price), 3);
    }

    /** إجمالي السطر للزبون = (التكلفة + الزيادة) × الكمية */
    public function lineTotal(): float
    {
        return round((float) $this->quantity * (float) $this->unit_price, 3);
    }
}
