<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * الدفعة 6 (إضافات فقط، لا حذف ولا تعديل لبيانات قائمة):
     * - جدول الموردين، ومورد لكل سطر قطعة غيار في أمر الصيانة
     * - في الإيصال: حقل "وذلك عن"، وربط إيصال الصرف بمورد أو بفني
     * - الحسابات التحليلية لطرق الدفع الأربع مع الرصيد الافتتاحي
     * - استحقاقات الفنيين (مبدأ الاستحقاق)
     */
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 50)->nullable();
            $table->string('address')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::table('maintenance_record_parts', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('part_id')->constrained('suppliers')->nullOnDelete();
        });

        Schema::table('treasuries', function (Blueprint $table) {
            $table->string('purpose')->nullable()->after('note');
            $table->foreignId('supplier_id')->nullable()->after('maintenance_record_id')->constrained('suppliers')->nullOnDelete();
            $table->foreignId('mechanic_id')->nullable()->after('supplier_id')->constrained('mechanics')->nullOnDelete();
        });

        Schema::create('payment_method_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('method')->unique(); // cash_amount / transfer_amount / card_amount / cheque_amount
            $table->string('name');
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (['cash_amount' => 'النقدية', 'cheque_amount' => 'الصكوك', 'transfer_amount' => 'الحوالات', 'card_amount' => 'البطاقات'] as $method => $name) {
            \Illuminate\Support\Facades\DB::table('payment_method_accounts')->insert([
                'method' => $method, 'name' => $name, 'opening_balance' => 0, 'opening_date' => null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::create('mechanic_accruals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mechanic_id')->constrained('mechanics');
            $table->foreignId('maintenance_record_id')->unique()->constrained('maintenance_records');
            $table->decimal('amount', 12, 2);
            $table->date('accrued_on');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mechanic_accruals');
        Schema::dropIfExists('payment_method_accounts');
        Schema::table('treasuries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mechanic_id');
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn('purpose');
        });
        Schema::table('maintenance_record_parts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::dropIfExists('suppliers');
    }
};
