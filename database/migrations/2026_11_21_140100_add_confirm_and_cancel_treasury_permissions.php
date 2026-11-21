<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    /**
     * صلاحيتان جديدتان تظهران في شاشة الأدوار (Shield) ويمكن منحهما ونزعهما:
     * - confirm_treasury: تأكيد الإيصال. تُمنح مبدئيا لمن يملك إنشاء الإيصالات.
     * - cancel_treasury: إلغاء الإيصال. تُمنح مبدئيا لدور super_admin فقط.
     * لا تحذف أي صلاحية موجودة.
     */
    public function up(): void
    {
        $confirm = Permission::findOrCreate('confirm_treasury', 'web');
        $cancel = Permission::findOrCreate('cancel_treasury', 'web');

        foreach (Role::where('guard_name', 'web')->get() as $role) {
            if ($role->name === 'super_admin') {
                $role->givePermissionTo([$confirm, $cancel]);
            } elseif ($role->hasPermissionTo('create_treasury')) {
                $role->givePermissionTo($confirm);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['confirm_treasury', 'cancel_treasury'] as $name) {
            Permission::where('name', $name)->where('guard_name', 'web')->first()?->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
