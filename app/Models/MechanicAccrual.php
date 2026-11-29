<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * استحقاق الفني عن أمر صيانة (مبدأ الاستحقاق): يُثبت مرة واحدة لكل أمر عندما يغطي المحصَّل من الزبون نصيب الفني.
 * الدفع للفني يكون بإيصال صرف مربوط بالفني؛ الرصيد المستحق = الاستحقاقات − المصروف له.
 */
class MechanicAccrual extends Model
{
    protected $fillable = ['mechanic_id', 'maintenance_record_id', 'amount', 'accrued_on'];

    protected $casts = [
        'amount' => 'decimal:3',
        'accrued_on' => 'date',
    ];

    public function mechanic()
    {
        return $this->belongsTo(Mechanic::class);
    }

    public function maintenanceRecord()
    {
        return $this->belongsTo(MaintenanceRecord::class);
    }

    /**
     * يثبت أو يحدّث استحقاق الفني عن الأمر إذا كان المحصَّل (الدفعة المقدمة + إيصالات القبض غير الملغاة) يغطي نصيب الفني.
     * لا يحذف استحقاقا ثبت من قبل (حتى لو أُلغي إيصال لاحقا)؛ يُعرض ذلك في التقرير للمراجعة.
     */
    public static function syncFor(MaintenanceRecord $order): ?self
    {
        $amount = round((float) $order->mechanic_amount, 3);
        if (!$order->mechanic_id || $amount <= 0) {
            return null;
        }

        $existing = static::where('maintenance_record_id', $order->id)->first();

        if ($order->paidAmount(confirmedOnly: true) + 0.001 < $amount) {
            return $existing;
        }

        if ($existing) {
            if ((float) $existing->amount !== $amount || (int) $existing->mechanic_id !== (int) $order->mechanic_id) {
                $existing->update(['amount' => $amount, 'mechanic_id' => $order->mechanic_id]);
            }

            return $existing;
        }

        return static::create([
            'mechanic_id' => $order->mechanic_id,
            'maintenance_record_id' => $order->id,
            'amount' => $amount,
            'accrued_on' => now()->toDateString(),
        ]);
    }
}
