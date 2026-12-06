<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الدفعة 14 (إضافة فقط):
 * - الزبون فرد أو شركة (وبيانات الشركة)؛ كل الزبائن الحاليين "فرد"
 * - مستندات مشاركة برابط مؤقت (واتساب / بريد)
 * - فهارس لتسريع الاستعلامات الأكثر استعمالا
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'customer_type')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('customer_type', 20)->default('individual')->after('id');
                $table->string('representative_name')->nullable();
                $table->string('representative_phone', 50)->nullable();
                $table->string('company_activity')->nullable();
                $table->string('legal_form', 60)->nullable();
                $table->longText('company_notes')->nullable();
            });
        }

        if (! Schema::hasTable('shared_documents')) {
            Schema::create('shared_documents', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->string('type', 20);                 // invoice | receipt
                $table->unsignedBigInteger('subject_id');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('channel', 20)->nullable();   // whatsapp | email
                $table->string('recipient')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->unsignedInteger('views')->default(0);
                $table->timestamps();
            });
        }

        $indexes = [
            'treasuries' => [['type', 'status'], ['maintenance_record_id'], ['supplier_id'], ['mechanic_id'], ['account_id'], ['transaction_date']],
            'maintenance_record_parts' => [['maintenance_record_id'], ['supplier_id']],
            'maintenance_records' => [['car_id'], ['service_date'], ['closed_at']],
            'cars' => [['customer_id']],
        ];
        foreach ($indexes as $table => $sets) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($sets as $cols) {
                if (! collect($cols)->every(fn($c) => Schema::hasColumn($table, $c))) {
                    continue;
                }
                $name = $table . '_' . implode('_', $cols) . '_perf_index';
                if (! Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn(Blueprint $t) => $t->index($cols, $name));
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_documents');
        Schema::table('customers', fn(Blueprint $t) => $t->dropColumn(['customer_type', 'representative_name', 'representative_phone', 'company_activity', 'legal_form', 'company_notes']));
    }
};
