<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * رقم الإيصال اليدوي (الدفتري). اختياري، لكنه فريد إن كُتب.
     * الرقم الآلي هو id الحالي. لا يحذف أي بيانات.
     */
    public function up(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->string('manual_receipt_no', 50)->nullable()->unique()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->dropUnique(['manual_receipt_no']);
            $table->dropColumn('manual_receipt_no');
        });
    }
};
