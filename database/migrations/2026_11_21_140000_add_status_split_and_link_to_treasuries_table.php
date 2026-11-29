<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * دفعة الإيصالات:
     * - حالة الإيصال: draft (مسودة) / confirmed (مؤكد، لا يُعدل) / cancelled (ملغي، لا يدخل التقارير)
     * - ربط الإيصال بأمر صيانة
     * - توزيع قيمة الإيصال على طرق الدفع: نقدي، حوالة، بطاقة، صك
     * - تاريخ أول طباعة وعدد مرات الطباعة
     *
     * لا يحذف أي بيانات. الإيصالات الحالية تبقى "مسودة" (فتبقى قابلة للتعديل كما كانت وتدخل التقارير)،
     * وتوزيعها كله نقدي.
     */
    public function up(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->string('status', 20)->default('draft')->after('type')->index();
            $table->foreignId('maintenance_record_id')->nullable()->after('account_id')
                ->constrained('maintenance_records')->nullOnDelete();

            $table->decimal('cash_amount', 12, 2)->default(0)->after('amount');
            $table->decimal('transfer_amount', 12, 2)->default(0)->after('cash_amount');
            $table->decimal('card_amount', 12, 2)->default(0)->after('transfer_amount');
            $table->decimal('cheque_amount', 12, 2)->default(0)->after('card_amount');

            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->unsignedInteger('print_count')->default(0);
        });

        DB::table('treasuries')->update(['cash_amount' => DB::raw('amount')]);
    }

    public function down(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('maintenance_record_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status', 'cash_amount', 'transfer_amount', 'card_amount', 'cheque_amount',
                'confirmed_at', 'cancelled_at', 'cancel_reason', 'printed_at', 'print_count',
            ]);
        });
    }
};
