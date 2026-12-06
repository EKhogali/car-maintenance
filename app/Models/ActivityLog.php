<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** سطر في سجل النشاط. يُكتب عبر App\Support\ActivityLogger. */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['properties' => 'array', 'created_at' => 'datetime'];

    /** أنواع الأحداث وتسمياتها */
    public static function eventLabels(): array
    {
        return [
            'login' => 'تسجيل دخول',
            'logout' => 'تسجيل خروج',
            'login_failed' => 'محاولة دخول فاشلة',
            'visit' => 'فتح شاشة',
            'report' => 'طلب تقرير',
            'create' => 'إضافة',
            'update' => 'تعديل',
            'confirm' => 'تأكيد إيصال',
            'unconfirm' => 'إلغاء تأكيد',
            'cancel' => 'إلغاء إيصال',
            'print' => 'طباعة',
            'export' => 'تصدير',
            'delete' => 'حذف',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function car()
    {
        return $this->belongsTo(Car::class);
    }

    public function maintenanceRecord()
    {
        return $this->belongsTo(MaintenanceRecord::class);
    }

    public function treasury()
    {
        return $this->belongsTo(Treasury::class);
    }
}
