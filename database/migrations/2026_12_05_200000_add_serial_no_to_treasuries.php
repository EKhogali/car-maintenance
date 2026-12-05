<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الرقم التسلسلي على طريقة أودو: لا يأخذ الإيصال رقما تسلسليا إلا عند اعتماده (تأكيده)،
 * بتسلسل مستقل لأوامر القبض وآخر لأذونات الصرف. المسودة بلا رقم.
 * الإيصالات المعتمدة سابقا (التي طُبعت برقمها الآلي القديم) تحتفظ بالرقم نفسه كي لا يختلف عمّا طُبع.
 * إضافة فقط: لا حذف ولا تعديل لأي قيمة مالية.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('treasuries', 'serial_no')) {
            Schema::table('treasuries', function (Blueprint $table) {
                $table->unsignedInteger('serial_no')->nullable()->after('id');
                $table->unique(['type', 'serial_no'], 'treasuries_type_serial_no_unique');
            });
        }

        // المعتمَد (أو الملغى بعد اعتماده) يحتفظ برقمه القديم
        DB::table('treasuries')
            ->whereNull('serial_no')
            ->where(fn($q) => $q->whereNotNull('confirmed_at')->orWhere('status', 'confirmed'))
            ->update(['serial_no' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->dropUnique('treasuries_type_serial_no_unique');
            $table->dropColumn('serial_no');
        });
    }
};
