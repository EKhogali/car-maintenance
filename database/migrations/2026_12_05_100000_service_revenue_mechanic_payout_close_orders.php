<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * إضافات فقط:
 * - إعدادان: حساب إيرادات الخدمات (أوامر القبض من أمر الصيانة)، وحساب صرف مستحقات الفنيين.
 *   يُبحث عن الحساب بالاسم أولا (إيراد للأول، غير إيراد للثاني) وإلا يُنشأ.
 * - maintenance_records: closed_at / closed_by (إقفال/ترحيل الأمر)
 * - صلاحيتا إقفال الأمر وإعادة فتحه
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
        });

        $now = now();

        $revenue = DB::table('accounts')->where('name', 'like', '%إيرادات خدمات%')->where('type', 'revenue')->orderBy('id')->value('id')
            ?? DB::table('accounts')->insertGetId(['name' => 'إيرادات خدمات', 'type' => 'revenue', 'created_at' => $now, 'updated_at' => $now]);

        $payout = DB::table('accounts')
            ->where(fn($q) => $q->where('name', 'like', '%مستحقات الفني%')->orWhere('name', 'like', '%أتعاب الفني%')->orWhere('name', 'like', '%مستحقات فني%'))
            ->where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'revenue'))
            ->orderBy('id')->value('id')
            ?? DB::table('accounts')->insertGetId(['name' => 'مستحقات الفنيين', 'type' => 'expense', 'created_at' => $now, 'updated_at' => $now]);

        foreach (['service_revenue_account_id' => $revenue, 'mechanic_payout_account_id' => $payout] as $key => $value) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert(['key' => $key, 'value' => (string) $value, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        $close = Permission::findOrCreate('close_maintenance::record', 'web');
        $reopen = Permission::findOrCreate('reopen_maintenance::record', 'web');
        foreach (Role::where('guard_name', 'web')->get() as $role) {
            if ($role->name === 'super_admin') {
                $role->givePermissionTo([$close, $reopen]);
            } elseif ($role->hasPermissionTo('update_maintenance::record')) {
                $role->givePermissionTo($close);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \Illuminate\Support\Facades\Cache::forget('settings.all');
    }

    public function down(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table) {
            $table->dropColumn(['closed_at', 'closed_by']);
        });
        DB::table('settings')->whereIn('key', ['service_revenue_account_id', 'mechanic_payout_account_id'])->delete();
        Permission::whereIn('name', ['close_maintenance::record', 'reopen_maintenance::record'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
