<?php

namespace App\Support;

use App\Models\PurchaseInvoiceLine;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Treasury;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** إنشاء إذن صرف (مسودة) لمورد من بنود فاتورة مشتريات، وتعليم البنود (وأسطرها في الأوامر) مدفوعة. */
class SupplierPayments
{
    /**
     * @param  Collection<int, PurchaseInvoiceLine>  $lineIds  معرّفات البنود المختارة
     */
    public static function payInvoiceLines(Supplier $supplier, int $invoiceId, array $lineIds, string $method): ?Treasury
    {
        return DB::transaction(function () use ($supplier, $invoiceId, $lineIds, $method) {
            // يُعاد الحساب لحظة الضغط من البنود غير المدفوعة فقط، فلا يُدفع بند مرتين
            $lines = PurchaseInvoiceLine::query()
                ->where('purchase_invoice_id', $invoiceId)
                ->whereIn('id', $lineIds ?: [0])
                ->unpaid()
                ->lockForUpdate()
                ->get();

            $amount = round((float) $lines->sum(fn($l) => $l->total()), 3);
            if ($lines->isEmpty() || $amount <= 0) {
                return null;
            }

            $receipt = Treasury::create([
                'type' => 'expense',
                'account_id' => Setting::partsExpenseAccountId(),
                'supplier_id' => $supplier->id,
                'purchase_invoice_id' => $invoiceId,
                'amount' => $amount,
                $method => $amount,
                'transaction_date' => now()->toDateString(),
            ]);

            foreach ($lines as $line) {
                $line->markPaid($receipt);
            }

            return $receipt;
        });
    }
}
