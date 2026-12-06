<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** مورد قطع الغيار */
class Supplier extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'note'];

    public function partUsages()
    {
        return $this->hasMany(MaintenanceRecordPart::class);
    }

    public function payments()
    {
        return $this->hasMany(Treasury::class);
    }

    public function purchaseInvoices()
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    /**
     * قيمة القطع المشتراة من هذا المورد بسعر التكلفة. لأمر معين: قطع ذلك الأمر.
     * لكل الأوامر: قطع الأوامر + بنود فواتير المشتريات غير المدرجة بعد في أي أمر (المدرجة محسوبة ضمن قطع أمرها).
     */
    public function purchasesTotal(?int $maintenanceRecordId = null): float
    {
        $parts = (float) $this->partUsages()
            ->when($maintenanceRecordId, fn($q) => $q->where('maintenance_record_id', $maintenanceRecordId))
            ->selectRaw('COALESCE(SUM(quantity * COALESCE(cost_price, unit_price)), 0) as total')
            ->value('total');

        if ($maintenanceRecordId) {
            return $parts;
        }

        $unassigned = (float) PurchaseInvoiceLine::query()
            ->whereNull('maintenance_record_part_id')
            ->whereHas('invoice', fn($q) => $q->where('supplier_id', $this->id))
            ->selectRaw('COALESCE(SUM(quantity * cost_price), 0) as total')
            ->value('total');

        return round($parts + $unassigned, 3);
    }

    /** المصروف فعلا لهذا المورد (أذونات صرف غير ملغاة) لكل الأوامر أو لأمر معين */
    public function paidTotal(?int $maintenanceRecordId = null): float
    {
        $direct = (float) $this->payments()
            ->where('type', 'expense')
            ->effective()
            ->when($maintenanceRecordId, fn($q) => $q->where('maintenance_record_id', $maintenanceRecordId))
            ->sum('amount');

        if (! $maintenanceRecordId) {
            return $direct;
        }

        // قطع هذا الأمر المدفوعة بإذن صرف من فاتورة مشتريات (الإذن غير مرتبط بالأمر نفسه): تُحتسب بتكلفتها
        $viaInvoice = MaintenanceRecordPart::query()
            ->where('maintenance_record_id', $maintenanceRecordId)->where('supplier_id', $this->id)
            ->whereHas('supplierReceipt', fn($r) => $r->where('status', '!=', Treasury::STATUS_CANCELLED)
                ->where(fn($q) => $q->whereNull('maintenance_record_id')->orWhere('maintenance_record_id', '!=', $maintenanceRecordId)))
            ->get()->sum(fn($p) => $p->costTotal());

        return round($direct + (float) $viaInvoice, 3);
    }
}
