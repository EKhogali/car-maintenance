<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Treasury extends Model
{
    /** @use HasFactory<\Database\Factories\TreasuryFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';

    /** التقارير تعدّ المؤكد فقط؛ تضع صفحة التقرير هنا true إن اختار المستخدم تضمين المسودات (لطلب واحد) */
    public static bool $includeDraftsInReports = false;

    /** طرق الدفع بالترتيب المعتمد لتوزيع القيمة: نقدي ثم حوالة ثم بطاقة ثم صك */
    public const PAYMENT_SPLIT = [
        'cash_amount' => 'نقدي',
        'transfer_amount' => 'حوالة',
        'card_amount' => 'بطاقة',
        'cheque_amount' => 'صك',
    ];

    protected $fillable = [
        'account_id',
        'maintenance_record_id',
        'supplier_id',
        'mechanic_id',
        'purpose',
        'amount',
        'cash_amount',
        'transfer_amount',
        'card_amount',
        'cheque_amount',
        'type',
        'receipt_type_id',
        'reference',
        'manual_receipt_no',
        'note',
        'created_by',
        'updated_by',
        'transaction_date',
        'customer_id',          // إيصال قبض من زبون بلا أمر صيانة (يربطه المراجع لاحقا)
        'purchase_invoice_id',  // إذن صرف مدفوع من فاتورة مشتريات
    ];

    protected $casts = [
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'printed_at' => 'datetime',
    ];

    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => 'مسودة',
            self::STATUS_CONFIRMED => 'مؤكد',
            self::STATUS_CANCELLED => 'ملغي',
        ];
    }

    /**
     * الحساب الذي يفرضه النظام من الإعدادات العامة (بلا تدخل المستخدم):
     * إذن صرف لمورد = مصروفات قطع الغيار، إذن صرف لفني = صرف مستحقات الفنيين، أمر قبض من أمر صيانة = إيرادات الخدمات.
     */
    public static function lockedAccountId(?string $type, $supplierId, $mechanicId, $orderId): ?int
    {
        if ($type === 'expense' && $supplierId) {
            return Setting::partsExpenseAccountId();
        }
        if ($type === 'expense' && $mechanicId) {
            return Setting::mechanicPayoutAccountId();
        }
        if ($type === 'income' && $orderId) {
            return Setting::serviceRevenueAccountId();
        }

        return null;
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function purchaseInvoice()
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }

    /** اسم الزبون: المسجَّل على الإيصال مباشرة، وإلا زبون أمر الصيانة المرتبط */
    public function customerName(): ?string
    {
        return $this->customer?->name ?? $this->maintenanceRecord?->car?->customer?->name;
    }

    /** أمر الصيانة المرتبط مقفل: كل مستنداته مجمّدة (لا إضافة ولا تعديل ولا تأكيد ولا إلغاء) */
    public function orderIsClosed(): bool
    {
        return (bool) $this->maintenanceRecord?->isClosed();
    }

    /** الإيصال على الحساب الوسيط (إيصال قبض ينتظر ربط المراجع) */
    public function isOnIntermediateAccount(): bool
    {
        $id = Setting::intermediateAccountId();

        return $id && (int) $this->account_id === $id;
    }

    /** مسودة تُطبع دون تأكيد: فقط إيصالات الحساب الوسيط (زبون يسدد قيمة متأخرة على أمر مقفل) */
    public function canPrintDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT && $this->isOnIntermediateAccount();
    }

    public function canPrint(): bool
    {
        return $this->isConfirmed() || $this->canPrintDraft();
    }

    /**
     * الإيصالات التي تدخل التقارير: المؤكدة فقط افتراضيا، ومعها المسودات عند اختيار "تضمين المسودات".
     * الملغي لا يدخل أبدا (يبقى للرجوع إليه فقط).
     */
    public function scopeCounted(Builder $query, bool $includeDrafts = false): Builder
    {
        return $query->whereIn('status', $includeDrafts
            ? [self::STATUS_CONFIRMED, self::STATUS_DRAFT]
            : [self::STATUS_CONFIRMED]);
    }

    /** نوع أمر القبض (إيراد خدمة، إيرادات أخرى، تمويل خزينة...) */
    public function receiptType()
    {
        return $this->belongsTo(ReceiptType::class);
    }

    public function maintenanceRecord()
    {
        return $this->belongsTo(MaintenanceRecord::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function mechanic()
    {
        return $this->belongsTo(Mechanic::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function confirmer()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** الإيصالات التي تدخل التقارير (كل شيء عدا الملغي) */
    public function scopeEffective(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_CANCELLED);
    }

    /** المسودة فقط قابلة للتعديل أو الحذف؛ المؤكد والملغي مقفلان */
    public function isEditable(): bool
    {
        // المسودة فقط، وليس لأمر صيانة مقفل. (المسودة قد تكون عادت من "إلغاء التأكيد" فتُعدَّل ويُعاد تأكيدها بنفس رقمها)
        return ($this->status ?? self::STATUS_DRAFT) === self::STATUS_DRAFT && ! $this->orderIsClosed();
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /** الاعتماد: هنا فقط يأخذ الإيصال رقمه التسلسلي (تسلسل مستقل لكل نوع، بلا فجوات، على طريقة أودو) */
    public function confirm(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () {
            if ($this->serial_no === null) {
                $max = static::query()->where('type', $this->type)->lockForUpdate()->max('serial_no');
                // الرقم التالي: بعد آخر رقم صادر، ولا يقل عن "بداية الأرقام" في الإعدادات العامة
                $this->serial_no = max(((int) $max) + 1, (int) Setting::serialStart($this->type));
            }
            $this->status = self::STATUS_CONFIRMED;
            $this->confirmed_at = now();
            $this->confirmed_by = auth()->id();
            $this->save();
        });
    }

    /** الرقم الذي يُعرض للمستخدم: التسلسلي للمعتمد، و"مسودة" لما لم يُعتمد بعد */
    public function getDisplayNoAttribute(): string
    {
        if ($this->serial_no !== null) {
            return (string) $this->serial_no;
        }

        return $this->status === self::STATUS_CANCELLED ? 'ملغى (بلا رقم)' : 'مسودة (بلا رقم)';
    }

    /**
     * السقف المسموح لإيصال: إجمالي إيصالات القبض لا يزيد عن قيمة أمر الصيانة، وإجمالي الصرف للمورد لا يزيد عن مشترياته
     * (في الأمر أو الفاتورة أو كل الأوامر)، وإجمالي الصرف للفني لا يزيد عن نصيبه من الأمر.
     * يُحسب بباقي الإيصالات غير الملغاة (مسودة ومؤكدة) دون الإيصال نفسه ($exceptId) حتى لا يحجب نفسه.
     * يعيد null حين لا ينطبق سقف (قبض بلا أمر، أمر قديم قبل بدء الاحتساب، صرف عام).
     *
     * @return array{label:string, limit:float, used:float, available:float, scope:string}|null
     */
    public static function allowance(?string $type, $orderId, $supplierId, $mechanicId, $invoiceId, ?int $exceptId = null): ?array
    {
        $orderId = filled($orderId) ? (int) $orderId : null;
        $sumOf = fn(Builder $q) => (float) $q->when($exceptId, fn($qq) => $qq->where('id', '!=', $exceptId))->effective()->sum('amount');
        $make = fn(string $label, float $limit, float $used, string $scope) => [
            'label' => $label, 'limit' => round($limit, 3), 'used' => round($used, 3),
            'available' => round(max(0, $limit - $used), 3), 'scope' => $scope,
        ];

        if ($type === 'income') {
            $order = $orderId ? MaintenanceRecord::find($orderId) : null;
            if (! $order || $order->isLegacy()) {
                return null;
            }

            return $make('المتبقي على الزبون', (float) $order->due, $sumOf(static::query()->where('type', 'income')->where('maintenance_record_id', $order->id)), 'أمر الصيانة رقم ' . $order->id);
        }

        if ($type !== 'expense') {
            return null;
        }

        if ($invoiceId && ($invoice = PurchaseInvoice::find($invoiceId))) {
            return $make('المتبقي للمورد', $invoice->total(), $sumOf(static::query()->where('type', 'expense')->where('purchase_invoice_id', $invoice->id)), 'فاتورة المشتريات رقم ' . $invoice->id);
        }

        if ($supplierId && ($supplier = Supplier::find($supplierId))) {
            $paid = $supplier->paidTotal($orderId);
            if ($exceptId && ($ex = static::find($exceptId)) && $ex->type === 'expense' && ! $ex->isCancelled()
                && (int) $ex->supplier_id === (int) $supplierId && (!$orderId || (int) $ex->maintenance_record_id === $orderId)) {
                $paid -= (float) $ex->amount;
            }

            return $make('المتبقي للمورد', $supplier->purchasesTotal($orderId), $paid, $orderId ? 'أمر الصيانة رقم ' . $orderId : 'كل مشتريات المورد');
        }

        if ($mechanicId && $orderId && ($order = MaintenanceRecord::find($orderId))) {
            return $make('المتبقي للفني', (float) $order->mechanic_amount,
                $sumOf(static::query()->where('type', 'expense')->where('mechanic_id', $mechanicId)->where('maintenance_record_id', $order->id)), 'أمر الصيانة رقم ' . $order->id);
        }

        return null;
    }

    /** ملاحظات كشف الحساب: "وذلك عن" ثم "قيمة كذا عن أمر صيانة رقم كذا" */
    public function statementNote(): string
    {
        $parts = array_filter([
            $this->purpose ?: $this->note,
            $this->maintenance_record_id
                ? 'قيمة ' . \App\Support\Fmt::money($this->amount) . ' د.ل عن أمر صيانة رقم ' . $this->maintenance_record_id
                : null,
        ]);

        return implode(' — ', $parts);
    }

    public static function capMessage(array $cap, float $amount): string
    {
        $m = fn($v) => \App\Support\Fmt::money($v);

        return 'المبلغ (' . $m($amount) . ') يتجاوز المسموح في ' . $cap['scope'] . ': الإجمالي ' . $m($cap['limit'])
            . '، المسجَّل سابقا ' . $m($cap['used']) . '، فالمتاح ' . $m($cap['available']) . ' د.ل فقط.';
    }

    /** إلغاء التأكيد: يعود الإيصال مسودة (يحتفظ برقمه التسلسلي) ليُعدَّل ثم يُؤكَّد من جديد */
    public function unconfirm(): void
    {
        $this->status = self::STATUS_DRAFT;
        $this->confirmed_at = null;
        $this->confirmed_by = null;
        $this->save();
    }

    public function cancel(?string $reason = null): void
    {
        $this->status = self::STATUS_CANCELLED;
        $this->cancelled_at = now();
        $this->cancelled_by = auth()->id();
        $this->cancel_reason = $reason;
        $this->save();
    }

    /**
     * المتبقي بعد هذا الإيصال (يُطبع تحت المبلغ)، محسوبا لحظة هذا الإيصال (الإيصالات الأقدم منه وهو نفسه، غير الملغاة):
     * - أمر قبض مرتبط بأمر صيانة: قيمة الأمر − المقبوض، والمتبقي على الزبون.
     * - إذن صرف لمورد: ثمن قطعه (بسعر التكلفة) − المصروف له، والمتبقي للمورد (في الأمر المرتبط أو في كل الأوامر).
     * - إذن صرف لفني في أمر: نصيبه من الأمر − المصروف له.
     * يعيد null حين لا ينطبق (بلا أمر ولا مورد ولا فني).
     *
     * @return array{label: string, value: float, scope: string}|null
     */
    public function remainingInfo(): ?array
    {
        $upToThis = fn($q) => $q->where('id', '<=', $this->id)->effective();
        $order = $this->maintenanceRecord;

        if ($this->type === 'income') {
            if (! $order) {
                return null;
            }
            $paid = (float) $order->receipts()->where('type', 'income')->where($upToThis)->sum('amount');
            $value = $order->isLegacy() ? 0.0 : round((float) $order->due - $paid, 3);

            return ['label' => 'المتبقي على الزبون', 'value' => $value, 'scope' => 'لأمر الصيانة رقم ' . $order->id];
        }

        if ($this->purchase_invoice_id && $this->purchaseInvoice) {
            $paid = (float) static::query()->where('type', 'expense')->where('purchase_invoice_id', $this->purchase_invoice_id)
                ->where($upToThis)->sum('amount');

            return [
                'label' => 'المتبقي للمورد',
                'value' => round($this->purchaseInvoice->total() - $paid, 3),
                'scope' => 'لفاتورة المشتريات رقم ' . $this->purchase_invoice_id,
            ];
        }

        if ($this->supplier_id && $this->supplier) {
            $orderId = $order?->id;
            $paid = (float) static::query()->where('type', 'expense')->where('supplier_id', $this->supplier_id)
                ->when($orderId, fn($q) => $q->where('maintenance_record_id', $orderId))
                ->where($upToThis)->sum('amount');

            return [
                'label' => 'المتبقي للمورد',
                'value' => round($this->supplier->purchasesTotal($orderId) - $paid, 3),
                'scope' => $orderId ? 'لأمر الصيانة رقم ' . $orderId : 'على كل الأوامر',
            ];
        }

        if ($this->mechanic_id && $order) {
            $paid = (float) static::query()->where('type', 'expense')->where('mechanic_id', $this->mechanic_id)
                ->where('maintenance_record_id', $order->id)->where($upToThis)->sum('amount');

            return [
                'label' => 'المتبقي للفني',
                'value' => round((float) $order->mechanic_amount - $paid, 3),
                'scope' => 'لأمر الصيانة رقم ' . $order->id,
            ];
        }

        return null;
    }

    public function markPrinted(): void
    {
        $this->printed_at ??= now();
        $this->print_count = ($this->print_count ?? 0) + 1;
        $this->saveQuietly();

        \App\Support\ActivityLogger::log('print', 'طباعة ' . ($this->type === 'income' ? 'أمر قبض' : 'إذن صرف') . ' ' . ($this->serial_no ? 'رقم ' . $this->serial_no : 'مسودة (مرجع ' . $this->id . ')') . ' (الطباعة رقم ' . $this->print_count . ')', $this);
    }

    protected static function booted()
    {
        // إذن الصرف لمورد: الحساب هو حساب مصروفات قطع الغيار من الإعدادات العامة دائما، بلا تدخل من المستخدم
        static::saving(function ($treasury) {
            // أمر الصيانة المقفل تتجمد كل مستنداته: لا إضافة ولا تعديل ولا تأكيد ولا إلغاء (الطباعة وحدها تبقى)
            $closedOrders = \App\Models\MaintenanceRecord::query()
                ->whereIn('id', array_filter([$treasury->maintenance_record_id, $treasury->getOriginal('maintenance_record_id')]))
                ->whereNotNull('closed_at')->exists();
            if ($closedOrders) {
                throw new \DomainException('أمر الصيانة مقفل: لا يمكن إضافة أو تعديل أو تأكيد أو إلغاء المستندات المرتبطة به. أعد فتح الأمر أولا.');
            }

            // السقف: لا يتجاوز إجمالي الإيصالات قيمة المصدر (أمر الصيانة / مشتريات المورد / نصيب الفني)
            if (! $treasury->isCancelled() && (! $treasury->exists || $treasury->isDirty(['amount', 'type', 'maintenance_record_id', 'supplier_id', 'mechanic_id', 'purchase_invoice_id']))) {
                $cap = static::allowance($treasury->type, $treasury->maintenance_record_id, $treasury->supplier_id, $treasury->mechanic_id, $treasury->purchase_invoice_id, $treasury->exists ? $treasury->id : null);
                if ($cap && (float) $treasury->amount > $cap['available'] + 0.0005) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['data.amount' => static::capMessage($cap, (float) $treasury->amount)]);
                }
            }

            // الحساب التلقائي من الإعدادات يُفرض عند الإنشاء أو عند تغيير الأطراف، ولا يُفرض فوق حساب اختاره المراجع صراحة
            $linkChanged = ! $treasury->exists || ($treasury->isDirty(['supplier_id', 'mechanic_id', 'maintenance_record_id']) && ! $treasury->isDirty('account_id'));
            if ($linkChanged && ($acc = static::lockedAccountId($treasury->type, $treasury->supplier_id, $treasury->mechanic_id, $treasury->maintenance_record_id))) {
                $treasury->account_id = $acc;
            }

            // قبض بلا أمر صيانة وبلا حساب: يُحمَّل على الحساب الوسيط حتى يربطه المراجع
            if ($treasury->type === 'income' && ! $treasury->maintenance_record_id && ! $treasury->account_id && ($mid = Setting::intermediateAccountId())) {
                $treasury->account_id = $mid;
            }

            // إن لم تُستعمل حوالة ولا بطاقة ولا صك فالمبلغ كله نقدي (حتى لو تغيّر المبلغ دون تحديث خانة النقدي)
            // النقدي = المبلغ − (حوالة + بطاقة + صك)
            $others = collect(['transfer_amount', 'card_amount', 'cheque_amount'])->sum(fn($f) => (float) ($treasury->{$f} ?? 0));
            if ($treasury->amount > 0) {
                $treasury->cash_amount = round(max(0, (float) $treasury->amount - $others), 3);
            }
        });

        static::creating(function ($treasury) {
            $treasury->created_by = auth()->id();
            $treasury->status ??= self::STATUS_DRAFT;

            // إن لم يُوزَّع المبلغ فهو نقدي بالكامل
            $split = collect(array_keys(self::PAYMENT_SPLIT))->sum(fn($f) => (float) ($treasury->{$f} ?? 0));
            if ($split == 0 && $treasury->amount > 0) {
                $treasury->cash_amount = $treasury->amount;
            }
        });

        static::updating(function ($treasury) {
            $treasury->updated_by = auth()->id();
        });

        // تأكيد أمر قبض قد يغطي نصيب الفني، فيُثبت استحقاقه
        static::saved(function ($treasury) {
            if ($treasury->type === 'income' && $treasury->maintenance_record_id && $treasury->maintenanceRecord) {
                MechanicAccrual::syncFor($treasury->maintenanceRecord);
            }
        });
    }
}
