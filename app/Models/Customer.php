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
        'notes',
        'customer_type',        // individual | company
        'representative_name',
        'representative_phone',
        'company_activity',
        'legal_form',
        'company_notes',        // ملاحظات منسقة (HTML)
    ];

    public const TYPE_INDIVIDUAL = 'individual';
    public const TYPE_COMPANY = 'company';

    public static function typeLabels(): array
    {
        return [self::TYPE_INDIVIDUAL => 'فرد', self::TYPE_COMPANY => 'شركة'];
    }

    /** الأنواع القانونية للشركات */
    public static function legalForms(): array
    {
        return [
            'ذات مسؤولية محدودة' => 'ذات مسؤولية محدودة',
            'مساهمة' => 'مساهمة',
            'قابضة' => 'قابضة',
            'تضامن' => 'تضامن',
            'توصية بسيطة' => 'توصية بسيطة',
            'مؤسسة فردية' => 'مؤسسة فردية',
            'شخص واحد' => 'شخص واحد',
            'أخرى' => 'أخرى',
        ];
    }

    public function isCompany(): bool
    {
        return $this->customer_type === self::TYPE_COMPANY;
    }

    public function cars()
{
    return $this->hasMany(Car::class);
}

    public function maintenanceRecords()
    {
        return $this->hasManyThrough(MaintenanceRecord::class, Car::class);
    }

    /** أوامر القبض المرتبطة بأوامر صيانة سيارات هذا الزبون */
    public function receiptsQuery()
    {
        return Treasury::query()
            ->where('type', 'income')
            ->whereHas('maintenanceRecord.car', fn($q) => $q->where('customer_id', $this->id));
    }

    /**
     * إجمالي المتبقي على الزبون في كل أوامره = مجموع المستحق − أوامر القبض غير الملغاة المرتبطة بها
     * (نفس تعريف المتبقي داخل أمر العمل؛ المستحق محسوب أصلا بعد الخصم والدفعة المقدمة القديمة).
     * الأوامر القديمة (قبل تاريخ بدء المتابعة) سُددت قبل تشغيل النظام فلا تدخل في الحساب.
     */
    public function remainingTotal(): float
    {
        $due = (float) $this->maintenanceRecords()->tracked()->sum('due');
        $receipts = (float) $this->receiptsQuery()->effective()
            ->whereHas('maintenanceRecord', fn($q) => $q->tracked())
            ->sum('amount');

        return round($due - $receipts, 3);
    }

    /** أرقام وإحصائيات أوامر الزبون: القيمة الكلية والمدفوع والمتبقي، وعدد المكتمل/غير المكتمل والخالص/غير الخالص */
    public function orderStats(): array
    {
        $orders = $this->maintenanceRecords()->get();
        $receipts = $this->receiptsQuery()->effective()
            ->selectRaw('maintenance_record_id, SUM(amount) as total')
            ->groupBy('maintenance_record_id')
            ->pluck('total', 'maintenance_record_id');

        $settled = 0;
        foreach ($orders as $order) {
            $remaining = $order->isLegacy() ? 0 : round((float) $order->due - (float) ($receipts[$order->id] ?? 0), 3);
            if ($remaining <= 0) {
                $settled++;
            }
        }
        $completed = $orders->where('status', MaintenanceRecord::STATUS_COMPLETED)->count();

        return [
            'count' => $orders->count(),
            'total' => round((float) $orders->sum('due'), 3),
            'paid' => round((float) $receipts->sum(), 3),
            'remaining' => $this->remainingTotal(),
            'completed' => $completed,
            'in_progress' => $orders->count() - $completed,
            'settled' => $settled,
            'unsettled' => $orders->count() - $settled,
        ];
    }
}