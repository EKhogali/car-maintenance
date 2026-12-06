<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * سجل النشاط: كل ما يجري في النظام (دخول وخروج، فتح الشاشات، الإضافة والتعديل، الإيصالات، التقارير، التصدير...)
 * مع سياق للفلترة (الزبون، أمر الصيانة، السيارة، الإيصال). إضافة فقط. الحذف لصلاحية خاصة (للمدير العام).
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('user_name')->nullable();
                $table->string('event', 40)->index();
                $table->text('description');
                $table->string('subject_type')->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable()->index();
                $table->unsignedBigInteger('maintenance_record_id')->nullable()->index();
                $table->unsignedBigInteger('car_id')->nullable()->index();
                $table->unsignedBigInteger('treasury_id')->nullable()->index();
                $table->string('url', 500)->nullable();
                $table->string('ip', 64)->nullable();
                $table->json('properties')->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        foreach (['view_any', 'view', 'delete', 'delete_any'] as $prefix) {
            Permission::findOrCreate("{$prefix}_activity::log", 'web');
        }
        foreach (Role::where('guard_name', 'web')->where('name', 'super_admin')->get() as $role) {
            $role->givePermissionTo(['view_any_activity::log', 'view_activity::log', 'delete_activity::log', 'delete_any_activity::log']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Permission::where('name', 'like', '%\_activity::log')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
