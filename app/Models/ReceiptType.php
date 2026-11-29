<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** نوع أمر القبض (جدول جانبي قابل للزيادة): إيراد خدمة (أمر عمل)، إيرادات أخرى، تمويل خزينة... */
class ReceiptType extends Model
{
    /** النوع الذي يُختار تلقائيا للإيصال المضاف من داخل أمر الصيانة */
    public const SERVICE_REVENUE_ID = 1;

    protected $fillable = ['name', 'receipt_kind', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function treasuries()
    {
        return $this->hasMany(Treasury::class);
    }

    public function scopeActiveFor(Builder $query, string $kind = 'income'): Builder
    {
        return $query->where('receipt_kind', $kind)->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
