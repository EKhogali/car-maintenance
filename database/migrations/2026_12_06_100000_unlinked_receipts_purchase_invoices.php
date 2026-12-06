<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * الدفعة 12 (إضافة فقط، لا حذف ولا تعديل لأي قيمة مالية):
 * - treasuries.customer_id: إيصال قبض من زبون بلا أمر صيانة (يربطه المراجع لاحقا)
 * - treasuries.purchase_invoice_id: إذن صرف مدفوع من فاتورة مشتريات
 * - فواتير المشتريات وبنودها، وربط بند الفاتورة بسطر القطعة في أمر الصيانة
 * - صلاحيات: إلغاء تأكيد إيصال، شاشة ربط الإيصالات، وفواتير المشتريات
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('purchase_invoices')) {
            Schema::create('purchase_invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers');
                $table->date('invoice_date');
                $table->string('reference')->nullable();   // رقم فاتورة المورد الورقية
                $table->text('note')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('purchase_invoice_lines')) {
            Schema::create('purchase_invoice_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('purchase_invoice_id')->constrained('purchase_invoices');
                $table->foreignId('part_id')->nullable()->constrained('parts');
                $table->decimal('quantity', 10, 2)->default(1);
                $table->decimal('cost_price', 14, 3)->default(0);
                // سطر القطعة في أمر الصيانة الذي استُهلك فيه هذا البند (null = غير مربوط بأمر)
                $table->unsignedBigInteger('maintenance_record_part_id')->nullable()->index();
                // إذن الصرف الذي دُفع به ثمن البند للمورد
                $table->unsignedBigInteger('supplier_receipt_id')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('treasuries', 'customer_id')) {
            Schema::table('treasuries', function (Blueprint $table) {
                $table->unsignedBigInteger('customer_id')->nullable()->after('maintenance_record_id')->index();
                $table->unsignedBigInteger('purchase_invoice_id')->nullable()->after('supplier_id')->index();
            });
        }

        if (! Schema::hasColumn('maintenance_record_parts', 'purchase_invoice_line_id')) {
            Schema::table('maintenance_record_parts', function (Blueprint $table) {
                $table->unsignedBigInteger('purchase_invoice_line_id')->nullable()->index();
            });
        }

        $this->permissions();
    }

    private function permissions(): void
    {
        $prefixes = ['view', 'view_any', 'create', 'update', 'restore', 'restore_any', 'replicate', 'reorder', 'delete', 'delete_any', 'force_delete', 'force_delete_any'];
        foreach ($prefixes as $prefix) {
            Permission::findOrCreate("{$prefix}_purchase::invoice", 'web');
        }
        Permission::findOrCreate('unconfirm_treasury', 'web');
        Permission::findOrCreate('page_ReceiptReview', 'web');

        foreach (Role::where('guard_name', 'web')->get() as $role) {
            $isSuper = $role->name === 'super_admin';
            foreach ($prefixes as $prefix) {
                if ($isSuper || $role->hasPermissionTo("{$prefix}_supplier")) {
                    $role->givePermissionTo("{$prefix}_purchase::invoice");
                }
            }
            // من يؤكد الإيصالات (المراجع المالي والمدير) يلغي التأكيد ويربط الإيصالات
            if ($isSuper || $role->hasPermissionTo('confirm_treasury')) {
                $role->givePermissionTo(['unconfirm_treasury', 'page_ReceiptReview']);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('maintenance_record_parts', fn(Blueprint $t) => $t->dropColumn('purchase_invoice_line_id'));
        Schema::table('treasuries', fn(Blueprint $t) => $t->dropColumn(['customer_id', 'purchase_invoice_id']));
        Schema::dropIfExists('purchase_invoice_lines');
        Schema::dropIfExists('purchase_invoices');
        Permission::where('name', 'like', '%\_purchase::invoice')->orWhereIn('name', ['unconfirm_treasury', 'page_ReceiptReview'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
