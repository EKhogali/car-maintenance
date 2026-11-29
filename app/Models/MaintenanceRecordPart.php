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
        'part_name',
        'quantity',
        'cost_price',   // سعر التكلفة (فاتورة الشراء) - داخلي فقط، لا يظهر في المطبوعات
        'markup',       // قيمة الزيادة على الوحدة (أتعاب الشراء)
        'unit_price',   // السعر للزبون = التكلفة + الزيادة
    ];

    protected static function booted(): void
    {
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

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function part()
    {
        return $this->belongsTo(Part::class);
    }
}
