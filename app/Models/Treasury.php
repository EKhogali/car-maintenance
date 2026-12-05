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
        return ($this->status ?? self::STATUS_DRAFT) === self::STATUS_DRAFT && is_null($this->printed_at);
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
    }

    protected static function booted()
    {
        // إذن الصرف لمورد: الحساب هو حساب مصروفات قطع الغيار من الإعدادات العامة دائما، بلا تدخل من المستخدم
        static::saving(function ($treasury) {
            if ($acc = static::lockedAccountId($treasury->type, $treasury->supplier_id, $treasury->mechanic_id, $treasury->maintenance_record_id)) {
                $treasury->account_id = $acc;
            }

            // إن لم تُستعمل حوالة ولا بطاقة ولا صك فالمبلغ كله نقدي (حتى لو تغيّر المبلغ دون تحديث خانة النقدي)
            $others = collect(['transfer_amount', 'card_amount', 'cheque_amount'])->sum(fn($f) => (float) ($treasury->{$f} ?? 0));
            if ($others == 0 && $treasury->amount > 0) {
                $treasury->cash_amount = $treasury->amount;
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
