<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    /**
     * صلاحية جديدة: change_date_treasury = تعديل تاريخ الإيصال.
     * تاريخ الإيصال يُملأ تلقائيا بتاريخ اليوم ويكون للقراءة فقط، إلا لمن يملك هذه الصلاحية.
     * تُمنح مبدئيا لدور super_admin فقط، ويمكن منحها لأي دور من شاشة الأدوار.
     */
    public function up(): void
    {
        $permission = Permission::findOrCreate('change_date_treasury', 'web');

        Role::where('guard_name', 'web')->where('name', 'super_admin')->first()?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'change_date_treasury')->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
