<?php

use App\Models\MaintenanceRecord;
use App\Models\MechanicAccrual;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1) دليل الحسابات المعتمد من المحاسب (ملف الحسابات.xlsx، 42 حسابا: 11 أصول، 5 إيرادات، 26 مصروفات).
 *    الحسابات الحالية المطابقة بوضوح تُعاد تسميتها (فتبقى إيصالاتها عليها)، والناقصة تُضاف، ولا يُحذف شيء.
 * 2) توحيد نسبة الفني كنسبة مئوية: القيم الكسرية (0.45) تصبح 45، وتصحيح مستحق الفني وحصة الشركة
 *    في الأوامر التي كانت نسبتها مئوية أصلا (كانت تُضرب دون قسمة على 100 فتتضخم).
 * 3) صلاحية edit_pct_mechanic بدل أرقام المستخدمين الثابتة، وإزالة الاطلاع على المستخدمين والأدوار من دور المراجع المالي.
 */
return new class extends Migration
{
    /** الاسم الحالي => الاسم في دليل الحسابات */
    protected array $renames = [
        'إيصالات قبض' => 'ايراد خدمات',
        'مواد تنظيف' => 'مصروف مواد التنظيف',
        'قرطاسية' => 'مصروف القرطاسية',
        'مصاريف ضيافة' => 'مصروف ضيافة واعاشة',
        'مرتبات' => 'مصروف المرتبات',
        'كهرباء' => 'مصروف الكهرباء',
        'وقود' => 'مصروف وقود للشركة سيارة ومولد',
        'إيجارات مقر' => 'مصروف الايجار',
        'تعبئة كروت الاتصالات والانترنت' => 'مصروف هاتف والانترنت',
        'مواد خاصه بالصيانه' => 'مصروف مواد خاصة بالصيانة',
        'مصاريف نقل' => 'مصروف النقل والمناولة',
        'ملابس خاصه بالموظفين' => 'مصروف ملابس للعاملين',
    ];

    /** [الاسم، النوع، الوصف] */
    protected array $chart = [
        ['الخزينة الرئيسية', 'asset', null],
        ['مصرف الاندلس', 'asset', null],
        ['مصرف الوحدة', 'asset', null],
        ['مصرف الجمهورية', 'asset', null],
        ['بطاقة', 'asset', null],
        ['اثاث', 'asset', null],
        ['اجهزة هواتف', 'asset', null],
        ['اجهزة وطابعات', 'asset', null],
        ['الات ومعدات', 'asset', null],
        ['سيارات', 'asset', null],
        ['مبنى', 'asset', null],
        ['ايراد خدمات', 'revenue', 'جميع إيراد الخدمات'],
        ['إيرادات أخرى', 'revenue', 'ايراد بيع الخردة والزيوت المستعملة'],
        ['تمويل الخزينة من طه القصير', 'revenue', null],
        ['تمويل الخزينة من شركة أقساط للتسوق', 'revenue', null],
        ['خصم مكتسب', 'revenue', 'في حالة حصول الشركة على تخفيض على مشتريات يمثل ايراد للشركة ويخصم من اجمالي الفاتورة'],
        ['مصروف اتعاب مهنية', 'expense', null],
        ['مصروف الايجار', 'expense', null],
        ['مصروف القرطاسية', 'expense', null],
        ['مصروف الكهرباء', 'expense', null],
        ['مصروف المرتبات', 'expense', null],
        ['مصروف النقل والمناولة', 'expense', null],
        ['مصروف تسييل نقدية للخزينة', 'expense', null],
        ['مصروف دعاية وإعلان', 'expense', null],
        ['مصروف رسوم دمغة وضرائب', 'expense', null],
        ['مصروف زيوت وشحوم سيارات', 'expense', null],
        ['مصروف شراء قطع غيار السيارات', 'expense', null],
        ['مصروف صيانة سيارة الشركة', 'expense', null],
        ['مصروف صيانة مولد الشركة', 'expense', null],
        ['مصروف ضيافة واعاشة', 'expense', null],
        ['مصروف عاملة عارضة', 'expense', null],
        ['مصروف غسيل سيارات', 'expense', null],
        ['مصروف قطع غيار أوامر الصيانة', 'expense', null],
        ['مصروف مستلزمات الحاسوب', 'expense', null],
        ['مصروف ملابس للعاملين', 'expense', null],
        ['مصروف مواد التنظيف', 'expense', null],
        ['مصروف مواد بناء', 'expense', null],
        ['مصروف مواد خاصة بالصيانة', 'expense', null],
        ['مصروف نسبة الفنيين', 'expense', null],
        ['مصروف هاتف والانترنت', 'expense', null],
        ['مصروف وقود للشركة سيارة ومولد', 'expense', null],
        ['مصروف متنوعة', 'expense', null],
    ];

    public function up(): void
    {
        $now = now();

        // 1) دليل الحسابات
        foreach ($this->renames as $old => $new) {
            $account = DB::table('accounts')->whereRaw('TRIM(name) = ?', [$old])->first();
            if ($account && ! DB::table('accounts')->where('name', $new)->exists()) {
                DB::table('accounts')->where('id', $account->id)->update(['name' => $new, 'updated_at' => $now]);
            }
        }
        foreach ($this->chart as [$name, $type, $description]) {
            $existing = DB::table('accounts')->where('name', $name)->first();
            if ($existing) {
                DB::table('accounts')->where('id', $existing->id)->update(array_filter([
                    'type' => $type,
                    'description' => $existing->description ?: $description,
                    'updated_at' => $now,
                ], fn($v) => $v !== null));
            } else {
                DB::table('accounts')->insert([
                    'name' => $name,
                    'type' => $type,
                    'description' => $description,
                    'opening_balance' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2) نسبة الفني كنسبة مئوية
        $inflated = DB::table('maintenance_records')->where('mechanic_pct', '>=', 1)->pluck('id');
        DB::table('mechanics')->where('work_pct', '>', 0)->where('work_pct', '<', 1)->update(['work_pct' => DB::raw('work_pct * 100')]);
        DB::table('maintenance_records')->where('mechanic_pct', '>', 0)->where('mechanic_pct', '<', 1)->update(['mechanic_pct' => DB::raw('mechanic_pct * 100')]);

        // الأوامر ذات النسبة المئوية أصلا: إعادة حساب مستحق الفني وحصة الشركة من المجاميع المحفوظة فقط
        foreach (DB::table('maintenance_records')->whereIn('id', $inflated)->get() as $r) {
            $services = max(0, (float) $r->services_total - (float) $r->discount);
            $mechanic = round($services * (float) $r->mechanic_pct / 100, 3);
            $company = round($services + (float) $r->parts_total * 0.1 - $mechanic - (float) $r->supervisor_amount, 3);
            DB::table('maintenance_records')->where('id', $r->id)->update(['mechanic_amount' => $mechanic, 'company_amount' => $company]);
        }
        foreach (MaintenanceRecord::whereIn('id', $inflated)->get() as $order) {
            MechanicAccrual::syncFor($order);
        }

        // 3) الصلاحيات
        $permId = DB::table('permissions')->where('name', 'edit_pct_mechanic')->where('guard_name', 'web')->value('id')
            ?? DB::table('permissions')->insertGetId(['name' => 'edit_pct_mechanic', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $superAdmin = DB::table('roles')->where('name', 'super_admin')->value('id');
        if ($superAdmin && ! DB::table('role_has_permissions')->where(['permission_id' => $permId, 'role_id' => $superAdmin])->exists()) {
            DB::table('role_has_permissions')->insert(['permission_id' => $permId, 'role_id' => $superAdmin]);
        }

        $auditor = DB::table('roles')->where('name', 'المراجع المالي')->value('id');
        if ($auditor) {
            $ids = DB::table('permissions')->whereIn('name', ['view_user', 'view_any_user', 'view_role', 'view_any_role'])->pluck('id');
            DB::table('role_has_permissions')->where('role_id', $auditor)->whereIn('permission_id', $ids)->delete();
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // تغييرات بيانات؛ الرجوع يكون من النسخة الاحتياطية
    }
};
