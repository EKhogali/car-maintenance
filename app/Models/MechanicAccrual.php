<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * استحقاق الفني عن أمر صيانة (مبدأ الاستحقاق): لا يستحق الفني أتعابه قبل أن يغطي المحصَّل من الزبون نصيبه.
 * تاريخ الاستحقاق = تاريخ أمر القبض (المؤكد) الذي أصبح به المحصَّل مغطيا لنصيب الفني.
 * الدفع للفني يكون بإذن صرف مربوط بالفني؛ الرصيد المستحق = الاستحقاقات − المصروف له.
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
     * تاريخ تغطية نصيب الفني: نجمع المحصَّل بالترتيب الزمني (الدفعة المقدمة القديمة بتاريخ الأمر، ثم أوامر القبض المؤكدة)
     * ونأخذ تاريخ أول أمر قبض بلغ به المجموع نصيب الفني. null = لم يُغطَّ بعد.
     */
    public static function coverageDate(MaintenanceRecord $order, float $amount): ?string
    {
        $running = round((float) $order->advance_payment, 3);
        if ($running + 0.001 >= $amount) {
            return \Illuminate\Support\Carbon::parse($order->service_date)->toDateString();
        }

        $receipts = $order->receipts()->where('type', 'income')->where('status', Treasury::STATUS_CONFIRMED)
            ->orderBy('transaction_date')->orderBy('id')->get(['transaction_date', 'amount']);

        foreach ($receipts as $r) {
            $running += (float) $r->amount;
            if ($running + 0.001 >= $amount) {
                return \Illuminate\Support\Carbon::parse($r->transaction_date)->toDateString();
            }
        }

        return null;
    }

    /**
     * يثبت أو يحدّث استحقاق الفني عن الأمر. $recompute = إعادة احتساب كاملة (من زر الاحتساب):
     * يُحدَّث المبلغ والتاريخ، ويُلغى الاستحقاق إن لم يعد المحصَّل يغطي نصيب الفني (مثلا بعد رفع النسبة).
     * بدون $recompute (الاحتساب التلقائي) لا يُحذف استحقاق ثبت من قبل.
     * الأمر المقفل لا يتغير استحقاقه أبدا.
     */
    public static function syncFor(MaintenanceRecord $order, bool $recompute = false): ?self
    {
        $existing = static::where('maintenance_record_id', $order->id)->first();

        if ($order->isClosed()) {
            return $existing;
        }

        $amount = round((float) $order->mechanic_amount, 3);
        if (! $order->mechanic_id || $amount <= 0) {
            if ($recompute && $existing) {
                $existing->delete();

                return null;
            }

            return $existing;
        }

        $date = static::coverageDate($order, $amount);

        if ($date === null) {
            if ($recompute && $existing) {
                $existing->delete();

                return null;
            }

            return $existing;
        }

        if ($existing) {
            $changed = (float) $existing->amount !== $amount
                || (int) $existing->mechanic_id !== (int) $order->mechanic_id
                || ($recompute && $existing->accrued_on?->toDateString() !== $date);
            if ($changed) {
                $existing->update(array_filter([
                    'amount' => $amount,
                    'mechanic_id' => $order->mechanic_id,
                    'accrued_on' => $recompute ? $date : null,
                ], fn($v) => $v !== null));
            }

            return $existing;
        }

        return static::create([
            'mechanic_id' => $order->mechanic_id,
            'maintenance_record_id' => $order->id,
            'amount' => $amount,
            'accrued_on' => $date,
        ]);
    }
}
