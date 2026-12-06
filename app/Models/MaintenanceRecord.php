<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Car;
use App\Models\Mechanic;
use App\Models\ServiceType;
use App\Models\MaintenanceRecordPart;


class MaintenanceRecord extends Model
{
    /** @use HasFactory<\Database\Factories\MaintenanceRecordFactory> */
    use HasFactory;
    protected $fillable = [
        'car_id',
        'mechanic_id',
        'service_date',
        'odometer_reading',
        'description',
        'cost',
        'discount',
        'earned_discount',            // خصم يقدمه المورد على فاتورة القطع (إيراد مكتسب)
        'earned_discount_supplier_id',
        'due',
        'status',
        'next_service_date',
        'mileage_at_service',
        'mechanic_pct',
        'advance_payment',
        'advance_payment_note',
        'mechanic_amount',
        'supervisor_pct',
        'supervisor_amount',
        'company_amount',
    ];

    protected static function booted(): void
    {
        // الإجماليات لم تعد حقولا في النموذج (تُحسب من الخدمات والقطع)، فيبدأ الأمر الجديد بصفر
        static::creating(function (self $order) {
            $order->cost ??= 0;
            $order->due ??= 0;
            $order->discount ??= 0;
        });

        // تعديل الدفعة المقدمة أو الفني أو النسبة قد يغير استحقاق الفني
        static::saved(fn(self $order) => MechanicAccrual::syncFor($order));
    }

    public function recalculateTotals(): void
    {
        if ($this->isClosed()) {
            return; // الأمر المقفل لا يُعاد حسابه
        }
        $this->load(['services', 'partUsages']);
        $servicesTotal = $this->services->sum('price'); // A
        $partsTotal = $this->partUsages->sum(fn($p) => $p->quantity * $p->unit_price); // F

        $discount = $this->discount ?? 0; // B
        $advance = $this->advance_payment ?? 0;
        $mechanicPct = (float) ($this->mechanic_pct ?? 0); // D: نسبة مئوية (45 = 45%)

        $discountedServiceTotal = max(0, $servicesTotal - $discount); // C = A - B

        // E = إجمالي الخدمات (قبل الخصم) × نسبة الفني / 100: الخصم الذي تمنحه الإدارة للزبون لا يمس أتعاب الفني
        $mechanicAmount = round($servicesTotal * $mechanicPct / 100, 3);
// dd($servicesTotal, $discount, $discountedServiceTotal, $mechanicAmount);
        // G = Supervisor share from parts (10% of F)
        $supervisorFromParts = round($partsTotal * 0.10, 3)  * 0.1;
// dd($supervisorFromParts * 0.1);
        // H = Supervisor share from service revenue (10% of Mechanic Share E)
        $supervisorFromServices = round($mechanicAmount * 0.10, 3);

        // M = Supervisor share from service after discount (10% of C)
        $supervisorFromDiscountedService = round($discountedServiceTotal * 0.10, 3);

        // Total Supervisor Amount (G + H + M)
        $supervisorAmount = $supervisorFromParts +  $supervisorFromDiscountedService;

        // Total Due = Discounted Service Total + Parts Total − الدفعة المقدمة القديمة (إن وُجدت)
        // الخصم المكتسب لا يدخل هنا: هو خصم من المورد لا من الزبون
        $due = max(0, $discountedServiceTotal + $partsTotal - (float) $advance);

        // Company Share = Due - Advance Payment - Parts Total - Mechanic Share - Supervisor Share
        $companyAmount = round(($discountedServiceTotal + ($partsTotal * 0.1))   - $mechanicAmount - $supervisorAmount, 3);
// dd($discountedServiceTotal , $partsTotal, $partsTotal * 0.1   , $mechanicAmount , $supervisorAmount, $companyAmount);
        // Update Model Fields
        $this->cost = $servicesTotal; // إجمالي الخدمات قبل الخصم
        $this->services_total = $servicesTotal;
        $this->parts_total = $partsTotal;
        $this->mechanic_amount = $mechanicAmount;
        $this->supervisor_amount = $supervisorAmount;
        $this->company_amount = $companyAmount;
        $this->due = $due;

        $this->saveQuietly(); // Prevent infinite loop if called from observer

        // استحقاق الفني يُثبت عندما يغطي المحصَّل نصيبه
        MechanicAccrual::syncFor($this);
    }


    // public function recalculateTotals(): void
    // {
    //     $servicesTotal = $this->services->sum('price');
    //     $partsTotal = $this->partUsages->sum(fn($p) => $p->quantity * $p->unit_price);

    //     $billablePartsTotal = $this->partUsages
    //         ->filter(fn($p) => $p->unit_price > 0)
    //         ->sum(fn($p) => $p->unit_price) ?? 0;

    //     $discount = $this->discount ?? 0;
    //     $advance = $this->advance_payment ?? 0;
    //     $mechanicPct = $this->mechanic_pct ?? 0;

    //     $discountedServiceTotal = max(0, $servicesTotal - $discount);

    //     $mechanicAmount = round($discountedServiceTotal * $mechanicPct / 100, 2);
    //     $supervisorAmount = round(($servicesTotal + $billablePartsTotal) * 0.10, 3);
    //     // $supervisorAmount = round(($servicesTotal + $partsTotal) * 0.10, 3);
    //     $due = $discountedServiceTotal + $partsTotal;
    //     $companyAmount = round($due - $advance - $partsTotal - $mechanicAmount - $supervisorAmount, 3);

    //     $this->services_total = $servicesTotal;
    //     $this->parts_total = $partsTotal;
    //     $this->mechanic_amount = $mechanicAmount;
    //     $this->supervisor_amount = $supervisorAmount;
    //     $this->company_amount = $companyAmount;
    //     $this->due = $due;

    //     $this->saveQuietly(); // Prevent infinite loop if called from observer
    // }



    public function car()
    {
        return $this->belongsTo(Car::class);
    }

    public function mechanic()
    {
        return $this->belongsTo(Mechanic::class);
    }

    public function partUsages()
    {
        return $this->hasMany(MaintenanceRecordPart::class);
    }

    public function usedParts()
    {
        return $this->hasMany(MaintenanceRecordPart::class);
    }

    public function getPartsTotalAttribute()
    {
        return $this->usedParts->sum(fn($usage) => $usage->quantity * $usage->unit_price);
    }

    public function serviceTypes()
    {
        return $this->belongsToMany(ServiceType::class)
            ->withPivot('price')
        ;
    }

    public function services()
    {
        return $this->hasMany(MaintenanceRecordServiceType::class);
    }

    public function receipts()
    {
        return $this->hasMany(Treasury::class);
    }

    public function mechanicAccrual()
    {
        return $this->hasOne(MechanicAccrual::class);
    }

    /**
     * المحصَّل من الزبون على هذا الأمر = الدفعة المقدمة (الطريقة القديمة) + أوامر القبض المرتبطة بالأمر.
     * $confirmedOnly: المؤكدة فقط (لإثبات استحقاق الفني)، وإلا فكل غير الملغاة (لعرض المتبقي).
     */
    public function paidAmount(bool $confirmedOnly = false): float
    {
        $receipts = $this->receipts()->where('type', 'income')
            ->when($confirmedOnly, fn($q) => $q->where('status', Treasury::STATUS_CONFIRMED), fn($q) => $q->effective())
            ->sum('amount');

        return round((float) $this->advance_payment + (float) $receipts, 3);
    }

    /** تاريخ بدء متابعة المتبقي على الزبائن (الأوامر قبله سُددت قبل تشغيل النظام وبلا إيصالات) */
    public static function receivablesStartDate(): string
    {
        return (string) config('app.receivables_start_date');
    }

    /** أمر قديم من قبل تشغيل النظام: يُعتبر مسددا ولا يدخل في المتبقي على الزبون */
    public function isLegacy(): bool
    {
        return $this->service_date && \Illuminate\Support\Carbon::parse($this->service_date)->toDateString() < static::receivablesStartDate();
    }

    public function scopeTracked($query)
    {
        return $query->whereDate('service_date', '>=', static::receivablesStartDate());
    }

    /** إجمالي أوامر القبض غير الملغاة المرتبطة بهذا الأمر */
    public function incomeReceiptsTotal(): float
    {
        return round((float) $this->receipts()->where('type', 'income')->effective()->sum('amount'), 3);
    }

    /**
     * المتبقي على الزبون لهذا الأمر = إجمالي أمر العمل (المستحق) − إجمالي أوامر القبض الخاصة بالأمر.
     * (المستحق يُحسب في النموذج بعد طرح الخصم والدفعة المقدمة القديمة، فلا تُطرح الدفعة المقدمة مرة ثانية.)
     * الأوامر القديمة (قبل تشغيل النظام) مسددة: المتبقي صفر.
     */
    public function remainingAmount(): float
    {
        if ($this->isLegacy()) {
            return 0.0;
        }

        return round((float) $this->due - $this->incomeReceiptsTotal(), 3);
    }

    /** إيراد الخدمات = إجمالي الخدمات بعد الخصم المسموح */
    public function servicesRevenue(): float
    {
        return round(max(0, (float) $this->services()->sum('price') - (float) $this->discount), 3);
    }

    /** مكسب القطع = مجموع (سعر الزبون − التكلفة) × الكمية؛ القطع بلا تكلفة مسجلة لا مكسب فيها */
    public function partsProfit(): float
    {
        return round((float) $this->partUsages()->get()->sum(fn($p) => ((float) $p->unit_price - (float) ($p->cost_price ?? $p->unit_price)) * (float) $p->quantity), 3);
    }

    /** المتبقي للفني عن هذا الأمر = نصيبه − المصروف له (أذونات صرف غير ملغاة مرتبطة بالأمر) */
    public function mechanicRemainingAmount(): float
    {
        $paid = (float) $this->receipts()->where('type', 'expense')->whereNotNull('mechanic_id')->effective()->sum('amount');

        return round((float) $this->mechanic_amount - $paid, 3);
    }

    /** حالة الأمر: قيد التنفيذ / مكتمل */
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';

    public static function statusLabels(): array
    {
        return [
            self::STATUS_IN_PROGRESS => 'قيد التنفيذ',
            self::STATUS_COMPLETED => 'مكتمل',
        ];
    }

    /** الأمر المقفل (المرحَّل): لا يُعدَّل ولا يُعاد احتساب استحقاق الفني فيه */
    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function close(): void
    {
        $this->recalculateTotals();
        MechanicAccrual::syncFor($this->refresh(), recompute: true);
        $this->forceFill(['closed_at' => now(), 'closed_by' => auth()->id()])->saveQuietly();
    }

    public function reopen(): void
    {
        $this->forceFill(['closed_at' => null, 'closed_by' => null])->saveQuietly();
    }

    /** احتساب / إعادة احتساب الأتعاب واستحقاق الفني (لا يعمل على الأمر المقفل) */
    public function recomputeMechanicAccrual(): ?MechanicAccrual
    {
        if ($this->isClosed()) {
            return $this->mechanicAccrual;
        }
        $this->recalculateTotals();

        return MechanicAccrual::syncFor($this->refresh(), recompute: true);
    }

    /** الأوامر المفتوحة (غير المقفلة) */
    public function scopeOpen($query)
    {
        return $query->whereNull('closed_at');
    }

    /** المورد الذي قدّم الخصم المكتسب */
    public function earnedDiscountSupplier()
    {
        return $this->belongsTo(Supplier::class, 'earned_discount_supplier_id');
    }

    /** الموردون الذين اشتُريت منهم قطع هذا الأمر */
    public function suppliers()
    {
        return Supplier::whereIn('id', $this->partUsages()->whereNotNull('supplier_id')->select('supplier_id'))->orderBy('name')->get();
    }

    public function scopeDueSoon($query)
    {
        return $query->whereDate('next_due_date', '<=', now()->addDays(3));
    }

}
