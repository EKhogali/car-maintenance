<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    /** @use HasFactory<\Database\Factories\CustomerFactory> */
    use HasFactory;
    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'city',
        'state',
        'zip_code',
        'national_id',
    ];

    public function cars()
{
    return $this->hasMany(Car::class);
}

    public function maintenanceRecords()
    {
        return $this->hasManyThrough(MaintenanceRecord::class, Car::class);
    }

    /** إيصالات القبض المرتبطة بأوامر صيانة سيارات هذا الزبون */
    public function receiptsQuery()
    {
        return Treasury::query()
            ->where('type', 'income')
            ->whereHas('maintenanceRecord.car', fn($q) => $q->where('customer_id', $this->id));
    }

    /**
     * إجمالي المتبقي على الزبون في كل أوامره (المستحق − الدفعة المقدمة − إيصالات القبض غير الملغاة).
     * الأوامر القديمة (قبل تاريخ بدء المتابعة) سُددت قبل تشغيل النظام فلا تدخل في الحساب.
     */
    public function remainingTotal(): float
    {
        $orders = $this->maintenanceRecords()->tracked();
        $due = (float) (clone $orders)->sum('due');
        $advance = (float) (clone $orders)->sum('advance_payment');
        $receipts = (float) $this->receiptsQuery()->effective()
            ->whereHas('maintenanceRecord', fn($q) => $q->tracked())
            ->sum('amount');

        return round($due - $advance - $receipts, 3);
    }
}