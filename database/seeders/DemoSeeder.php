<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Car;
use App\Models\Customer;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceRecordPart;
use App\Models\MaintenanceRecordServiceType;
use App\Models\Mechanic;
use App\Models\Part;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptType;
use App\Models\ServiceCategory;
use App\Models\ServiceType;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Treasury;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * بيانات تجريبية لنسخة العرض: 20 أمر صيانة بزبائن وسيارات وقطع وخدمات ودفعات متنوعة (كلها وهمية).
 * يمسح كل بيانات العمل أولا! لذلك يرفض العمل إلا إذا كانت APP_DEMO=true واسم قاعدة البيانات فيه "demo".
 * التشغيل: php artisan db:seed --class=DemoSeeder --force
 */
class DemoSeeder extends Seeder
{
    /** جداول بيانات العمل التي تُفرَّغ (لا تُمس الحسابات والإعدادات والأدوار والصلاحيات والمستخدمون) */
    private const WIPE = [
        'activity_logs', 'shared_documents', 'mechanic_accruals', 'purchase_invoice_lines', 'purchase_invoices',
        'tag_treasury', 'taggables', 'treasuries', 'maintenance_record_parts', 'maintenance_record_service_type',
        'maintenance_records', 'car_images', 'cars', 'customers', 'parts', 'service_types', 'service_categories',
        'suppliers', 'mechanics', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
    ];

    public function run(): void
    {
        $db = DB::connection()->getDatabaseName();
        if (! config('app.demo') || ! str_contains(strtolower($db), 'demo')) {
            throw new \RuntimeException("DemoSeeder يعمل فقط مع APP_DEMO=true وقاعدة بيانات اسمها يحوي demo (الحالية: {$db}).");
        }

        mt_srand(20261215); // نفس البيانات في كل مرة
        $this->wipe();

        $user = User::orderBy('id')->firstOrFail();
        auth()->setUser(User::where('name', 'like', '%محمد%')->first() ?? $user);

        $this->accounts();
        [$services, $parts, $suppliers, $mechanics] = $this->masterData();
        $cars = $this->customersAndCars();
        $this->orders($cars, $services, $parts, $suppliers, $mechanics);

        DB::table('activity_logs')->delete(); // لا يظهر سجل التوليد في العرض
        Cache::flush();
    }

    private function wipe(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (self::WIPE as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->truncate();
            }
        }
        DB::table('users')->update(['remember_token' => null]);
        Schema::enableForeignKeyConstraints();
        Cache::flush();
    }

    /** الحسابات المطلوبة للإعدادات التلقائية (تُنشأ إن لم توجد)، والأرصدة الافتتاحية */
    private function accounts(): void
    {
        Account::query()->update(['opening_balance' => 0, 'opening_date' => null]);
        DB::table('payment_method_accounts')->update(['opening_balance' => 0, 'opening_date' => null]);

        $pick = function (?int $id, string $name, string $type): int {
            return ($id && Account::whereKey($id)->exists()) ? $id : Account::firstOrCreate(['name' => $name], ['type' => $type, 'opening_balance' => 0])->id;
        };
        Setting::put(Setting::SERVICE_REVENUE_ACCOUNT, $pick(Setting::serviceRevenueAccountId(), 'إيراد الخدمات', 'revenue'));
        Setting::put(Setting::PARTS_EXPENSE_ACCOUNT, $pick(Setting::partsExpenseAccountId(), 'مصروفات قطع الغيار', 'expense'));
        Setting::put(Setting::MECHANIC_PAYOUT_ACCOUNT, $pick(Setting::mechanicPayoutAccountId(), 'مصروف نسبة الفنيين', 'expense'));
        Setting::put(Setting::EARNED_DISCOUNT_ACCOUNT, $pick(Setting::earnedDiscountAccountId(), 'خصم مكتسب', 'revenue'));
        Setting::put(Setting::INTERMEDIATE_ACCOUNT, Account::firstOrCreate(['name' => 'حساب وسيط للإيصالات'], ['type' => 'liability', 'opening_balance' => 0])->id);
        Setting::put(Setting::INCOME_SERIAL_START, null);
        Setting::put(Setting::EXPENSE_SERIAL_START, null);
    }

    private function masterData(): array
    {
        $catalog = [
            'الميكانيكا العامة' => [['تغيير زيت المحرك والفلتر', 40], ['ضبط المحرك', 150], ['تغيير سير التوقيت', 220], ['إصلاح تسريب زيت', 130]],
            'الفرامل والتعليق' => [['تغيير أقمشة الفرامل', 60], ['خرط الأقراص', 90], ['تغيير مساعدين', 120]],
            'الكهرباء' => [['فحص كمبيوتر', 30], ['إصلاح دينمو', 110], ['إصلاح أسلاك وإضاءة', 70]],
            'التكييف' => [['شحن غاز التكييف', 80], ['تنظيف دورة التكييف', 100]],
            'الإطارات' => [['ترصيص ووزن أذرعة', 50], ['تبديل إطارات', 40]],
        ];
        $services = [];
        foreach ($catalog as $cat => $list) {
            $category = ServiceCategory::create(['name' => $cat]);
            foreach ($list as [$name, $price]) {
                $s = new ServiceType(['name' => $name, 'price' => $price]);
                $s->service_category_id = $category->id;
                $s->save();
                $services[] = $s;
            }
        }

        $parts = [];
        foreach ([
            ['فلتر زيت', 'OF-101', 15], ['زيت محرك 4 لتر', 'OL-400', 70], ['فلتر هواء', 'AF-210', 25], ['أقمشة فرامل أمامية', 'BP-330', 90],
            ['شمعات احتراق (طقم)', 'SP-440', 60], ['بطارية 70 أمبير', 'BT-070', 320], ['سير مكيف', 'AC-550', 45], ['مساعد أمامي', 'SH-660', 180],
            ['طرمبة ماء', 'WP-770', 140], ['لمبة أمامية', 'LM-880', 12], ['ديسك فرامل', 'BD-990', 110], ['سير توقيت', 'TB-111', 95],
        ] as [$name, $code, $price]) {
            $parts[] = Part::create(['name' => $name, 'code' => $code, 'price' => $price]);
        }

        $suppliers = [];
        foreach ([['شركة الواحة لقطع الغيار', '0910000001', 'طرابلس - قرقارش'], ['مؤسسة المتوسط للمعدات', '0910000002', 'طرابلس - غوط الشعال'], ['محلات النخبة', '0910000003', 'جنزور']] as [$n, $p, $a]) {
            $suppliers[] = Supplier::create(['name' => $n, 'phone' => $p, 'address' => $a]);
        }

        $mechanics = [];
        foreach ([['سالم الفيتوري', 40], ['خالد المبروك', 45], ['يوسف الهادي', 35], ['عمر بن علي', 50]] as $i => [$n, $pct]) {
            $mechanics[] = Mechanic::create(['name' => $n, 'phone' => '092000000' . ($i + 1), 'work_pct' => $pct, 'is_active' => true]);
        }

        return [$services, $parts, $suppliers, $mechanics];
    }

    private function customersAndCars(): array
    {
        $people = ['أحمد المصراتي', 'فاطمة الزروق', 'محمود الشريف', 'سالمة الترهوني', 'عبدالله الككلي', 'نادية الورفلي', 'طارق الغرياني', 'هدى القمودي', 'مفتاح العجيلي', 'إيمان الدرسي', 'وليد البوسيفي', 'سارة الحاسي', 'رمضان الزليتني', 'أنس الفرجاني'];
        $companies = [
            ['شركة المسار للنقل', 'خالد الأمين', 'النقل والخدمات اللوجستية', 'ذات مسؤولية محدودة'],
            ['شركة الأفق للمقاولات', 'ناصر الحداد', 'المقاولات العامة', 'مساهمة'],
        ];
        $makes = [['تويوتا', 'كورولا'], ['هيونداي', 'النترا'], ['كيا', 'سيراتو'], ['نيسان', 'صني'], ['شيفروليه', 'كروز'], ['ميتسوبيشي', 'لانسر'], ['تويوتا', 'هايلكس'], ['هيونداي', 'توسان'], ['كيا', 'سبورتاج'], ['مازدا', '3']];
        $colors = ['أبيض', 'أسود', 'فضي', 'رمادي', 'أزرق', 'أحمر'];

        $customers = [];
        foreach ($people as $i => $name) {
            $customers[] = Customer::create(['customer_type' => 'individual', 'name' => $name, 'phone' => '091' . str_pad((string) (1000000 + $i * 7919), 7, '0'), 'city' => 'طرابلس', 'address' => ['جنزور', 'السراج', 'قرجي', 'حي الأندلس', 'تاجوراء'][$i % 5]]);
        }
        foreach ($companies as $i => [$n, $rep, $act, $form]) {
            $customers[] = Customer::create(['customer_type' => 'company', 'name' => $n, 'phone' => '021' . (4000000 + $i), 'city' => 'طرابلس', 'address' => 'طريق السواني',
                'representative_name' => $rep, 'representative_phone' => '092555000' . $i, 'company_activity' => $act, 'legal_form' => $form,
                'company_notes' => '<h3>ملاحظات</h3><ul><li>خصم خاص على أسطول الشركة</li><li><strong>الدفع</strong> خلال 30 يوما</li></ul>']);
        }

        $cars = [];
        foreach (range(0, 19) as $i) {
            // الشركتان تملكان أكثر من سيارة
            $customer = $i < 16 ? $customers[$i] : $customers[14 + ($i % 2)];
            [$make, $model] = $makes[$i % count($makes)];
            $cars[] = Car::create([
                'customer_id' => $customer->id, 'make' => $make, 'model' => $model, 'year' => 2012 + ($i % 11),
                'vin' => 'DEMO' . str_pad((string) (100000 + $i), 13, '0', STR_PAD_LEFT), 'license_plate' => '5-' . (100200 + $i * 137),
                'color' => $colors[$i % count($colors)], 'mileage' => 40000 + $i * 5300,
            ]);
        }

        return $cars;
    }

    private function orders(array $cars, array $services, array $parts, array $suppliers, array $mechanics): void
    {
        // [نوع الحالة] 0..5 مكتملة ومقفلة، 6..9 مسددة كاملة ومفتوحة، 10..15 دفعات جزئية، 16..19 بلا دفع بعد
        foreach (range(0, 19) as $i) {
            $car = $cars[$i];
            $mechanic = $mechanics[$i % count($mechanics)];
            $date = now()->subDays(38 - (int) ($i * 1.9))->startOfDay();
            $status = $i <= 9 ? 'completed' : ($i >= 16 ? 'in_progress' : ($i % 2 ? 'completed' : 'in_progress'));

            $order = new MaintenanceRecord();
            $order->forceFill([
                'car_id' => $car->id, 'mechanic_id' => $mechanic->id, 'mechanic_pct' => $mechanic->work_pct,
                'service_date' => $date->toDateString(), 'payment_method' => 1, 'odometer_reading' => $car->mileage + 1200,
                'first_check' => 'فحص أولي: الزبون يشكو من صوت وارتجاج عند الفرملة.', 'status' => $status,
                'discount' => $i % 6 === 2 ? 20 : 0, 'next_due_date' => $date->copy()->addMonths(3)->toDateString(),
            ])->save();

            foreach (collect(range(0, count($services) - 1))->shuffle(mt_rand())->take(1 + $i % 3) as $k) {
                (new MaintenanceRecordServiceType())->forceFill(['maintenance_record_id' => $order->id, 'service_type_id' => $services[$k]->id, 'price' => $services[$k]->price])->save();
            }

            $lines = [];
            foreach (collect(range(0, count($parts) - 1))->shuffle(mt_rand())->take($i % 7 === 6 ? 0 : 1 + $i % 3) as $n => $k) {
                $lines[] = MaintenanceRecordPart::create([
                    'maintenance_record_id' => $order->id, 'part_id' => $parts[$k]->id, 'supplier_id' => $suppliers[($i + $n) % count($suppliers)]->id,
                    'quantity' => 1 + ($n % 2), 'cost_price' => $parts[$k]->price, 'markup' => 10 + 5 * ($n % 3), 'unit_price' => $parts[$k]->price,
                ]);
            }

            $order->refresh()->recalculateTotals();
            $due = (float) $order->refresh()->due;

            // دفعات الزبون
            $plan = match (true) {
                $i <= 3 => [1.0],
                $i <= 5 => [0.5, 0.5],
                $i <= 9 => $i % 2 ? [0.3, 0.3, 0.4] : [0.6, 0.4],
                $i <= 12 => [0.4],
                $i <= 15 => [0.3, 0.3],
                default => [],
            };
            $paid = 0.0;
            foreach ($plan as $j => $share) {
                $amount = $j === count($plan) - 1 && $i <= 9 ? round($due - $paid, 3) : (float) round($due * $share);
                if ($amount <= 0) {
                    continue;
                }
                $paid += $amount;
                $split = $this->split($amount, $i + $j);
                $r = Treasury::create(['type' => 'income', 'amount' => $amount, 'maintenance_record_id' => $order->id,
                    'receipt_type_id' => ReceiptType::SERVICE_REVENUE_ID, 'transaction_date' => $date->copy()->addDays($j * 3)->min(now())->toDateString(),
                    'purpose' => $j ? 'دفعة من قيمة صيانة السيارة' : 'إيرادات خدمة صيانة'] + $split);
                // آخر دفعة في أمرين تبقى مسودة (لعرض التأكيد)
                if (! ($i >= 14 && $j === count($plan) - 1)) {
                    $r->confirm();
                }
            }

            // دفعات الموردين: كاملة للأوامر المقفلة، وجزئية لبعض الأوامر
            $pay = $i <= 7 ? collect($lines) : ($i % 3 === 0 ? collect($lines)->take(1) : collect());
            foreach ($pay->groupBy('supplier_id') as $supplierId => $group) {
                $amount = round($group->sum(fn($l) => $l->costTotal()), 3);
                if ($amount <= 0) {
                    continue;
                }
                $r = Treasury::create(['type' => 'expense', 'amount' => $amount, 'supplier_id' => $supplierId, 'maintenance_record_id' => $order->id,
                    'transaction_date' => $date->copy()->addDays(2)->min(now())->toDateString(), 'purpose' => 'ثمن قطع غيار']);
                MaintenanceRecordPart::whereIn('id', $group->pluck('id'))->update(['supplier_receipt_id' => $r->id]);
                $r->confirm();
            }

            // دفعات الفنيين
            $share = (float) $order->refresh()->mechanic_amount;
            if ($share > 0 && ($i <= 5 || in_array($i, [7, 9, 11]))) {
                $amount = $i <= 5 ? $share : (float) max(1, round($share / 2));
                Treasury::create(['type' => 'expense', 'amount' => $amount, 'mechanic_id' => $mechanic->id, 'maintenance_record_id' => $order->id,
                    'transaction_date' => $date->copy()->addDays(4)->min(now())->toDateString(), 'purpose' => 'صرف مستحقات الفني'])->confirm();
            }

            $order->refresh()->recomputeMechanicAccrual();
            if ($i % 5 === 1 && $lines) {
                $order->forceFill(['earned_discount' => 15, 'earned_discount_supplier_id' => $lines[0]->supplier_id])->save();
            }
            if ($i <= 5) {
                $order->refresh()->close();
            }
        }

        $this->extras($suppliers, $parts, $cars);
    }

    /** مصروفات عامة، وقبض بلا أمر على الحساب الوسيط، وفاتورة مشتريات */
    private function extras(array $suppliers, array $parts, array $cars): void
    {
        $expense = Account::where('type', 'expense')->orderBy('id')->first();
        foreach ([['إيجار الورشة', 800], ['فاتورة كهرباء', 190], ['مواد تنظيف', 65]] as $n => [$purpose, $amount]) {
            Treasury::create(['type' => 'expense', 'account_id' => $expense->id, 'amount' => $amount, 'transaction_date' => now()->subDays(10 - $n * 3)->toDateString(), 'purpose' => $purpose])->confirm();
        }

        // زبون يسدد قيمة متأخرة على أمر مقفل: إيصال بلا أمر على الحساب الوسيط ينتظر المراجع
        Treasury::create(['type' => 'income', 'amount' => 120, 'customer_id' => $cars[1]->customer_id, 'transaction_date' => now()->subDay()->toDateString(),
            'purpose' => 'دفعة متأخرة من زبون']);

        $invoice = PurchaseInvoice::create(['supplier_id' => $suppliers[0]->id, 'invoice_date' => now()->subDays(4)->toDateString(), 'reference' => 'INV-2026-118']);
        foreach ([[0, 10, 15], [1, 6, 70], [3, 4, 90]] as [$k, $q, $price]) {
            $invoice->lines()->create(['part_id' => $parts[$k]->id, 'quantity' => $q, 'cost_price' => $price]);
        }
    }

    /** توزيع متنوع لطرق الدفع */
    private function split(float $amount, int $n): array
    {
        return match ($n % 4) {
            1 => ['transfer_amount' => $amount],
            2 => ['cheque_amount' => round($amount / 2), 'cash_amount' => $amount - round($amount / 2)],
            3 => ['card_amount' => $amount],
            default => ['cash_amount' => $amount],
        };
    }
}
