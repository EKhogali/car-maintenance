<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    /**
     * صلاحيات شاشة الموردين بنفس أسلوب Shield. كل دور يأخذ من صلاحيات الموردين ما يقابل ما يملكه من صلاحيات قطع الغيار
     * (من يعرض القطع يعرض الموردين، ومن يضيف القطع يضيف الموردين...). لا تُحذف أي صلاحية موجودة.
     */
    public function up(): void
    {
        $prefixes = ['view', 'view_any', 'create', 'update', 'restore', 'restore_any', 'replicate', 'reorder', 'delete', 'delete_any', 'force_delete', 'force_delete_any'];

        foreach ($prefixes as $prefix) {
            Permission::findOrCreate("{$prefix}_supplier", 'web');
        }

        foreach (Role::where('guard_name', 'web')->get() as $role) {
            foreach ($prefixes as $prefix) {
                if ($role->name === 'super_admin' || $role->hasPermissionTo("{$prefix}_part")) {
                    $role->givePermissionTo("{$prefix}_supplier");
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'like', '%\_supplier')->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
