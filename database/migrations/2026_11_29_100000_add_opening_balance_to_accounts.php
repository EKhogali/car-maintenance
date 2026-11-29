<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الرصيد الافتتاحي وتاريخه لكل حساب في دليل الحسابات (يظهر في كشف حركة الحساب) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('accounts', 'opening_balance')) {
                $table->decimal('opening_balance', 13, 3)->default(0)->after('type');
            }
            if (! Schema::hasColumn('accounts', 'opening_date')) {
                $table->date('opening_date')->nullable()->after('opening_balance');
            }
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['opening_balance', 'opening_date']);
        });
    }
};
