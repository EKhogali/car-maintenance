<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * الدفعة 7 (إيصال القبض):
 * 1) نوع الحساب في دليل الحسابات (إيراد / مصروف / ...). الحسابات الحالية تُصنَّف من استعمالها:
 *    حساب لم يُستعمل إلا في إيصالات القبض = إيراد، وما استُعمل في الصرف = مصروف، وغير المستعمل يبقى بلا نوع.
 * 2) جدول جانبي "أنواع أمر القبض" قابل للزيادة، وحقل receipt_type_id في الخزينة (الإيصالات القديمة تبقى بلا نوع).
 * 3) كل المبالغ المالية بثلاث خانات عشرية (الدينار الليبي = 1000 درهم). توسيع فقط: لا تُفقد أي قيمة.
 * 4) صلاحيات شاشة أنواع أمر القبض بنفس أسلوب Shield، تُعطى لمن يملك ما يقابلها من صلاحيات الحسابات.
 */
return new class extends Migration {
    /** [جدول, عمود, الدقة الجديدة, يقبل null, القيمة الافتراضية] */
    protected array $money = [
        ['maintenance_record_parts', 'cost_price', 11, true, null],
        ['maintenance_record_parts', 'markup', 11, false, '0'],
        ['maintenance_record_parts', 'unit_price', 11, false, null],
        ['maintenance_record_service_type', 'price', 11, false, '0'],
        ['maintenance_records', 'advance_payment', 11, false, '0'],
        ['maintenance_records', 'company_amount', 11, true, null],
        ['maintenance_records', 'cost', 11, false, null],
        ['maintenance_records', 'discount', 11, false, null],
        ['maintenance_records', 'due', 11, false, null],
        ['maintenance_records', 'mechanic_amount', 11, true, null],
        ['maintenance_records', 'parts_total', 11, true, null],
        ['maintenance_records', 'services_total', 11, true, null],
        ['maintenance_records', 'supervisor_amount', 11, true, null],
        ['mechanic_accruals', 'amount', 13, false, null],
        ['parts', 'price', 11, false, null],
        ['payment_method_accounts', 'opening_balance', 15, false, '0'],
        ['service_types', 'price', 11, true, null],
        ['treasuries', 'amount', 13, false, null],
        ['treasuries', 'card_amount', 13, false, '0'],
        ['treasuries', 'cash_amount', 13, false, '0'],
        ['treasuries', 'cheque_amount', 13, false, '0'],
        ['treasuries', 'transfer_amount', 13, false, '0'],
    ];

    protected array $prefixes = ['view', 'view_any', 'create', 'update', 'restore', 'restore_any', 'replicate', 'reorder', 'delete', 'delete_any', 'force_delete', 'force_delete_any'];

    public function up(): void
    {
        // 1) نوع الحساب
        if (! Schema::hasColumn('accounts', 'type')) {
            Schema::table('accounts', function (Blueprint $table) {
                $table->string('type', 20)->nullable()->after('name')->index();
            });
        }

        $usage = DB::table('treasuries')
            ->select('account_id', DB::raw("sum(type = 'income') as inc"), DB::raw("sum(type = 'expense') as exp"))
            ->groupBy('account_id')
            ->get()
            ->keyBy('account_id');

        foreach (DB::table('accounts')->whereNull('type')->get() as $account) {
            $u = $usage->get($account->id);
            if (! $u) {
                continue;
            }
            $type = ((int) $u->exp === 0 && (int) $u->inc > 0) ? 'revenue' : 'expense';
            DB::table('accounts')->where('id', $account->id)->update(['type' => $type]);
        }

        // 2) أنواع أمر القبض
        if (! Schema::hasTable('receipt_types')) {
            Schema::create('receipt_types', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('receipt_kind', 20)->default('income'); // income = إيصال قبض (يمكن لاحقا أنواع للصرف)
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });

            $now = now();
            DB::table('receipt_types')->insert([
                ['name' => 'إيراد خدمة (أمر عمل)', 'receipt_kind' => 'income', 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name' => 'إيرادات أخرى', 'receipt_kind' => 'income', 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['name' => 'تمويل خزينة', 'receipt_kind' => 'income', 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
                ['name' => 'دفعة مقدمة (عربون)', 'receipt_kind' => 'income', 'is_active' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        if (! Schema::hasColumn('treasuries', 'receipt_type_id')) {
            Schema::table('treasuries', function (Blueprint $table) {
                $table->foreignId('receipt_type_id')->nullable()->after('type')->constrained('receipt_types')->nullOnDelete();
            });
        }

        // 3) ثلاث خانات عشرية
        foreach ($this->money as [$table, $column, $precision, $nullable, $default]) {
            $this->modify($table, $column, $precision, 3, $nullable, $default);
        }

        // 4) الصلاحيات
        foreach ($this->prefixes as $prefix) {
            Permission::findOrCreate("{$prefix}_receipt::type", 'web');
        }
        foreach (Role::where('guard_name', 'web')->get() as $role) {
            foreach ($this->prefixes as $prefix) {
                if ($role->name === 'super_admin' || $role->hasPermissionTo("{$prefix}_account")) {
                    $role->givePermissionTo("{$prefix}_receipt::type");
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach ($this->money as [$table, $column, $precision, $nullable, $default]) {
            $this->modify($table, $column, $precision - 1, 2, $nullable, $default);
        }

        if (Schema::hasColumn('treasuries', 'receipt_type_id')) {
            Schema::table('treasuries', function (Blueprint $table) {
                $table->dropConstrainedForeignId('receipt_type_id');
            });
        }
        Schema::dropIfExists('receipt_types');

        if (Schema::hasColumn('accounts', 'type')) {
            Schema::table('accounts', function (Blueprint $table) {
                $table->dropIndex(['type']);
                $table->dropColumn('type');
            });
        }

        Permission::where('name', 'like', '%\_receipt::type')->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function modify(string $table, string $column, int $precision, int $scale, bool $nullable, ?string $default): void
    {
        $sql = sprintf(
            'ALTER TABLE `%s` MODIFY `%s` DECIMAL(%d,%d) %s%s',
            $table,
            $column,
            $precision,
            $scale,
            $nullable ? 'NULL' : 'NOT NULL',
            $default !== null ? " DEFAULT {$default}" : ($nullable ? ' DEFAULT NULL' : ''),
        );

        DB::statement($sql);
    }
};
