<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Customer;
use App\Models\MaintenanceRecord;
use App\Models\Treasury;
use Illuminate\Database\Eloquent\Model;

/**
 * يكتب سجل النشاط. لا يُفشل أي طلب أبدا: أي خطأ في التسجيل يُبتلع (ويُكتب في سجل Laravel فقط).
 */
class ActivityLogger
{
    /** حقول لا تُسجَّل قيمها */
    private const HIDDEN = ['password', 'remember_token', 'updated_at', 'created_at'];

    public static function log(string $event, string $description, ?Model $subject = null, array $context = [], array $properties = []): void
    {
        try {
            $user = auth()->user();
            $request = app()->bound('request') ? request() : null;

            ActivityLog::create(array_merge(
                $subject ? static::contextFor($subject) : [],
                $context,
                [
                    'user_id' => $user?->id,
                    'user_name' => $user?->name,
                    'event' => $event,
                    'description' => mb_substr($description, 0, 2000),
                    'subject_type' => $subject ? class_basename($subject) : null,
                    'subject_id' => $subject?->getKey(),
                    'url' => $request && ! app()->runningInConsole() ? mb_substr($request->fullUrl(), 0, 500) : null,
                    'ip' => $request?->ip(),
                    'properties' => $properties ?: null,
                ],
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** الزبون وأمر الصيانة والسيارة والإيصال المرتبطة بالسجل المعني (للفلترة) */
    public static function contextFor(Model $m): array
    {
        $ctx = [];
        try {
            if ($m instanceof Customer) {
                $ctx['customer_id'] = $m->id;
            } elseif ($m instanceof Car) {
                $ctx['car_id'] = $m->id;
                $ctx['customer_id'] = $m->customer_id;
            } elseif ($m instanceof MaintenanceRecord) {
                $ctx['maintenance_record_id'] = $m->id;
                $ctx['car_id'] = $m->car_id;
                $ctx['customer_id'] = $m->car?->customer_id;
            } elseif ($m instanceof Treasury) {
                $ctx['treasury_id'] = $m->id;
                $ctx['maintenance_record_id'] = $m->maintenance_record_id;
                $ctx['car_id'] = $m->maintenanceRecord?->car_id;
                $ctx['customer_id'] = $m->customer_id ?? $m->maintenanceRecord?->car?->customer_id;
            } elseif (isset($m->maintenance_record_id) && $m->maintenance_record_id) {
                // خدمة أو قطعة داخل أمر صيانة
                $order = MaintenanceRecord::with('car')->find($m->maintenance_record_id);
                $ctx['maintenance_record_id'] = $m->maintenance_record_id;
                $ctx['car_id'] = $order?->car_id;
                $ctx['customer_id'] = $order?->car?->customer_id;
            }
        } catch (\Throwable) {
            // السياق اختياري
        }

        return $ctx;
    }

    /** التغييرات (قبل → بعد) بلا الحقول الحساسة أو الضوضائية */
    public static function changes(Model $m): array
    {
        $out = [];
        foreach ($m->getChanges() as $key => $new) {
            if (in_array($key, static::HIDDEN, true)) {
                continue;
            }
            $out[$key] = ['من' => static::scalar($m->getOriginal($key)), 'إلى' => static::scalar($new)];
        }

        return $out;
    }

    private static function scalar($v): mixed
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i:s');
        }

        return is_scalar($v) || $v === null ? (is_string($v) ? mb_substr($v, 0, 120) : $v) : '[...]';
    }
}
