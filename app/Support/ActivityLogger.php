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

    /** أسماء الحقول بالعربية لشرح التعديلات */
    public static function fieldLabel(string $key): string
    {
        static $map = [
            'name' => 'الاسم', 'phone' => 'الهاتف', 'email' => 'البريد', 'address' => 'العنوان', 'city' => 'المدينة', 'notes' => 'الملاحظات',
            'customer_type' => 'نوع الزبون', 'legal_form' => 'النوع القانوني', 'representative_name' => 'اسم المندوب', 'representative_phone' => 'هاتف المندوب',
            'company_activity' => 'نشاط الشركة', 'company_notes' => 'ملاحظات الشركة', 'national_id' => 'رقم الهوية',
            'make' => 'الماركة', 'model' => 'الطراز', 'year' => 'السنة', 'vin' => 'رقم الهيكل', 'license_plate' => 'اللوحة', 'color' => 'اللون',
            'price' => 'السعر', 'code' => 'الرمز', 'amount' => 'المبلغ', 'status' => 'الحالة', 'type' => 'النوع', 'purpose' => 'وذلك عن',
            'transaction_date' => 'تاريخ المعاملة', 'account_id' => 'الحساب', 'maintenance_record_id' => 'أمر الصيانة', 'supplier_id' => 'المورد',
            'mechanic_id' => 'الفني', 'customer_id' => 'الزبون', 'car_id' => 'السيارة', 'cash_amount' => 'نقدي', 'transfer_amount' => 'حوالة',
            'card_amount' => 'بطاقة', 'cheque_amount' => 'صك', 'discount' => 'الخصم المسموح', 'earned_discount' => 'الخصم المكتسب',
            'mechanic_pct' => 'نسبة الفني', 'service_date' => 'تاريخ الخدمة', 'odometer_reading' => 'قراءة العداد', 'quantity' => 'الكمية',
            'cost_price' => 'سعر التكلفة', 'markup' => 'القيمة المضافة', 'unit_price' => 'السعر للزبون', 'closed_at' => 'تاريخ الإقفال',
            'serial_no' => 'الرقم التسلسلي', 'opening_balance' => 'الرصيد الافتتاحي', 'value' => 'القيمة', 'key' => 'المفتاح',
            'reference' => 'المرجع', 'note' => 'ملاحظة', 'invoice_date' => 'تاريخ الفاتورة', 'work_pct' => 'نسبة الفني الافتراضية',
        ];

        return $map[$key] ?? $key;
    }

    /** نص يشرح العملية للقارئ: «الحقل كذا كان كذا وأصبح كذا» أو بيانات السجل المُضاف */
    public static function explain(?string $event, ?array $props): ?string
    {
        if (! $props) {
            return null;
        }
        if (isset($props['المعطيات'])) {
            return 'المعطيات: ' . collect($props['المعطيات'])->map(fn($v, $k) => $k . '=' . (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)))->implode('، ');
        }
        if (isset($props['البيانات'])) {
            return 'أُضيف بالبيانات: ' . collect($props['البيانات'])->map(fn($v, $k) => static::fieldLabel($k) . ': ' . $v)->implode('، ');
        }
        $lines = [];
        foreach ($props as $field => $change) {
            if (is_array($change) && array_key_exists('من', $change)) {
                $from = $change['من'] === null || $change['من'] === '' ? 'فارغا' : $change['من'];
                $to = $change['إلى'] === null || $change['إلى'] === '' ? 'فارغا' : $change['إلى'];
                $lines[] = 'الحقل «' . static::fieldLabel($field) . '» كان ' . $from . ' وأصبح ' . $to;
            }
        }

        return $lines ? implode('؛ ', $lines) : null;
    }

    /** بيانات سجل جديد (لشرح الإضافة)، بلا الحقول الحساسة وبحد أقصى 10 حقول */
    public static function snapshot(Model $m): array
    {
        return collect($m->getAttributes())
            ->except(array_merge(self::HIDDEN, ['id']))
            ->filter(fn($v) => $v !== null && $v !== '')
            ->map(fn($v) => static::scalar($v))
            ->take(10)->all();
    }

    private static function scalar($v): mixed
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i:s');
        }

        return is_scalar($v) || $v === null ? (is_string($v) ? mb_substr($v, 0, 120) : $v) : '[...]';
    }
}
