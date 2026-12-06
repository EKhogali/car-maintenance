<?php

namespace App\Observers;

use App\Models\Account;
use App\Models\Car;
use App\Models\Customer;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceRecordPart;
use App\Models\MaintenanceRecordServiceType;
use App\Models\Mechanic;
use App\Models\Part;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceLine;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Treasury;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

/** يسجل الإضافة والتعديل على السجلات الأساسية في سجل النشاط (وتأكيد/إلغاء الإيصالات). */
class ActivityObserver
{
    /** النماذج المراقبة */
    public static function models(): array
    {
        return [Customer::class, Car::class, MaintenanceRecord::class, MaintenanceRecordPart::class, MaintenanceRecordServiceType::class,
            Treasury::class, Supplier::class, Mechanic::class, Part::class, Account::class, PurchaseInvoice::class,
            PurchaseInvoiceLine::class, User::class, Setting::class];
    }

    public function created(Model $m): void
    {
        ActivityLogger::log('create', 'إضافة ' . $this->describe($m), $m, [], ['البيانات' => ActivityLogger::snapshot($m)]);
    }

    public function updated(Model $m): void
    {
        $changes = ActivityLogger::changes($m);
        if (! $changes) {
            return;
        }

        // الإيصال: تغيير الحالة حدث مستقل (تأكيد/إلغاء تأكيد/إلغاء)
        if ($m instanceof Treasury && isset($changes['status'])) {
            $to = $m->status;
            $event = match (true) {
                $to === Treasury::STATUS_CONFIRMED => 'confirm',
                $to === Treasury::STATUS_CANCELLED => 'cancel',
                default => 'unconfirm',
            };
            $label = ['confirm' => 'تأكيد', 'cancel' => 'إلغاء', 'unconfirm' => 'إلغاء تأكيد'][$event];
            ActivityLogger::log($event, $label . ' ' . $this->describe($m), $m, [], $changes);

            return;
        }

        ActivityLogger::log('update', 'تعديل ' . $this->describe($m) . ' (' . implode('، ', array_keys($changes)) . ')', $m, [], $changes);
    }

    private function describe(Model $m): string
    {
        $money = fn($v) => \App\Support\Fmt::money($v) . ' د.ل';

        return match (true) {
            $m instanceof Customer => 'زبون: ' . $m->name,
            $m instanceof Car => 'سيارة: ' . trim(($m->make ?? '') . ' ' . ($m->model ?? '')) . ' لوحة ' . ($m->license_plate ?? '-'),
            $m instanceof MaintenanceRecord => 'أمر صيانة رقم ' . $m->id,
            $m instanceof MaintenanceRecordPart => 'قطعة في أمر الصيانة رقم ' . $m->maintenance_record_id . ' (كمية ' . ((float) $m->quantity + 0) . ')',
            $m instanceof MaintenanceRecordServiceType => 'خدمة في أمر الصيانة رقم ' . $m->maintenance_record_id . ' (' . $money($m->price ?? 0) . ')',
            $m instanceof Treasury => ($m->type === 'income' ? 'أمر قبض' : 'إذن صرف') . ' ' . ($m->serial_no ? 'رقم ' . $m->serial_no : 'مسودة (مرجع ' . $m->id . ')') . ' بقيمة ' . $money($m->amount)
                . ($m->maintenance_record_id ? ' عن أمر الصيانة رقم ' . $m->maintenance_record_id : ''),
            $m instanceof Supplier => 'مورد: ' . $m->name,
            $m instanceof Mechanic => 'فني: ' . $m->name,
            $m instanceof Part => 'قطعة: ' . $m->name,
            $m instanceof Account => 'حساب: ' . $m->name,
            $m instanceof PurchaseInvoice => 'فاتورة مشتريات رقم ' . $m->id,
            $m instanceof PurchaseInvoiceLine => 'بند في فاتورة المشتريات رقم ' . $m->purchase_invoice_id,
            $m instanceof User => 'مستخدم: ' . $m->name,
            $m instanceof Setting => 'إعداد: ' . $m->key,
            default => class_basename($m) . ' #' . $m->getKey(),
        };
    }
}
