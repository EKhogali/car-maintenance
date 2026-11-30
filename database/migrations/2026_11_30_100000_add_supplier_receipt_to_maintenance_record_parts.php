<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الدفعة 10: ربط كل سطر قطعة غيار بإيصال الصرف الذي دُفع به ثمنها للمورد (supplier_receipt_id).
 * السطر "مدفوع للمورد" إذا كان مرتبطا بإيصال صرف غير ملغى.
 *
 * الدفعات القديمة كانت تُصرف بالمبلغ الإجمالي دون ربط بالقطع، فتُوزَّع هنا على قطع نفس المورد في نفس الأمر
 * بترتيب إضافتها: تُعلَّم القطعة مدفوعة ما دام مجموع تكلفة القطع المعلَّمة لا يتجاوز المصروف لهذا المورد في هذا الأمر.
 * لا تُغيَّر أي قيمة مالية.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('maintenance_record_parts', 'supplier_receipt_id')) {
            Schema::table('maintenance_record_parts', function (Blueprint $table) {
                $table->foreignId('supplier_receipt_id')->nullable()->after('supplier_id')
                    ->constrained('treasuries')->nullOnDelete();
            });
        }

        $payments = DB::table('treasuries')
            ->where('type', 'expense')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('maintenance_record_id')
            ->whereNotNull('supplier_id')
            ->select('maintenance_record_id', 'supplier_id', DB::raw('SUM(amount) as paid'), DB::raw('MAX(id) as last_id'))
            ->groupBy('maintenance_record_id', 'supplier_id')
            ->get();

        foreach ($payments as $p) {
            $remaining = round((float) $p->paid, 3);
            $lines = DB::table('maintenance_record_parts')
                ->where('maintenance_record_id', $p->maintenance_record_id)
                ->where('supplier_id', $p->supplier_id)
                ->whereNull('supplier_receipt_id')
                ->orderBy('id')
                ->get();

            foreach ($lines as $line) {
                $cost = round((float) $line->quantity * (float) ($line->cost_price ?? $line->unit_price), 3);
                if ($cost > $remaining + 0.0005) {
                    break;
                }
                DB::table('maintenance_record_parts')->where('id', $line->id)->update(['supplier_receipt_id' => $p->last_id]);
                $remaining = round($remaining - $cost, 3);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('maintenance_record_parts', 'supplier_receipt_id')) {
            Schema::table('maintenance_record_parts', function (Blueprint $table) {
                $table->dropConstrainedForeignId('supplier_receipt_id');
            });
        }
    }
};
