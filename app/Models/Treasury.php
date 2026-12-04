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

    public function confirm(): void
    {
        $this->status = self::STATUS_CONFIRMED;
        $this->confirmed_at = now();
        $this->confirmed_by = auth()->id();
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
