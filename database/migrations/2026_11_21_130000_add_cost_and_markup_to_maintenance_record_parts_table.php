<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * سعر التكلفة (فاتورة الشراء) وقيمة الزيادة لكل قطعة في أمر الصيانة.
     * unit_price يبقى كما هو = السعر للزبون، فلا تتغير الفواتير ولا الحسابات القديمة.
     * لا يحذف أي بيانات: الأسطر القديمة تأخذ تكلفة = سعر الزبون وزيادة = 0.
     */
    public function up(): void
    {
        Schema::table('maintenance_record_parts', function (Blueprint $table) {
            $table->decimal('cost_price', 10, 2)->nullable()->after('quantity');
            $table->decimal('markup', 10, 2)->default(0)->after('cost_price');
        });

        DB::table('maintenance_record_parts')
            ->whereNull('cost_price')
            ->update(['cost_price' => DB::raw('unit_price'), 'markup' => 0]);
    }

    public function down(): void
    {
        Schema::table('maintenance_record_parts', function (Blueprint $table) {
            $table->dropColumn(['cost_price', 'markup']);
        });
    }
};
