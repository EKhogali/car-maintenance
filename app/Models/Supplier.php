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

    /** قيمة القطع المشتراة من هذا المورد بسعر التكلفة (لكل الأوامر أو لأمر معين) */
    public function purchasesTotal(?int $maintenanceRecordId = null): float
    {
        return (float) $this->partUsages()
            ->when($maintenanceRecordId, fn($q) => $q->where('maintenance_record_id', $maintenanceRecordId))
            ->selectRaw('COALESCE(SUM(quantity * COALESCE(cost_price, unit_price)), 0) as total')
            ->value('total');
    }

    /** المصروف فعلا لهذا المورد (إيصالات صرف غير ملغاة) لكل الأوامر أو لأمر معين */
    public function paidTotal(?int $maintenanceRecordId = null): float
    {
        return (float) $this->payments()
            ->where('type', 'expense')
            ->effective()
            ->when($maintenanceRecordId, fn($q) => $q->where('maintenance_record_id', $maintenanceRecordId))
            ->sum('amount');
    }
}
