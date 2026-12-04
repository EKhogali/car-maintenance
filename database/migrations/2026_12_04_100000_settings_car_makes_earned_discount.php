<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * الدفعة 11 (إضافات فقط، لا حذف):
 * - جدول settings (إعدادات عامة) مع إعدادين: حساب مصروفات قطع الغيار، وحساب الخصم المكتسب
 * - جدول car_makes (الشركات المصنعة) يُملأ بقائمة عالمية مع ما هو مكتوب فعلا في cars.make
 * - maintenance_records: earned_discount (الخصم المكتسب من المورد) + المورد
 * - صلاحيات: شاشة الشركات المصنعة وشاشة الإعدادات العامة
 * الحسابان يُبحث عنهما بالاسم أولا فلا يتكرر حساب موجود في الإنتاج.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('car_makes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();      // الاسم المخزَّن في cars.make
            $table->string('name_en')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('maintenance_records', function (Blueprint $table) {
            $table->decimal('earned_discount', 11, 3)->default(0)->after('discount');
            $table->unsignedBigInteger('earned_discount_supplier_id')->nullable()->after('earned_discount');
        });

        $makes = [
            ['تويوتا', 'Toyota'], ['نيسان', 'Nissan'], ['هيونداي', 'Hyundai'], ['كيا', 'Kia'], ['هوندا', 'Honda'],
            ['مازدا', 'Mazda'], ['ميتسوبيشي', 'Mitsubishi'], ['سوزوكي', 'Suzuki'], ['سوبارو', 'Subaru'], ['إيسوزو', 'Isuzu'],
            ['لكزس', 'Lexus'], ['إنفينيتي', 'Infiniti'], ['أكيورا', 'Acura'], ['دايهاتسو', 'Daihatsu'],
            ['فورد', 'Ford'], ['شيفروليه', 'Chevrolet'], ['جي إم سي', 'GMC'], ['كاديلاك', 'Cadillac'], ['كرايسلر', 'Chrysler'],
            ['دودج', 'Dodge'], ['جيب', 'Jeep'], ['رام', 'Ram'], ['لينكولن', 'Lincoln'], ['تسلا', 'Tesla'], ['بيوك', 'Buick'],
            ['مرسيدس بنز', 'Mercedes-Benz'], ['بي إم دبليو', 'BMW'], ['أودي', 'Audi'], ['فولكس فاجن', 'Volkswagen'],
            ['بورش', 'Porsche'], ['أوبل', 'Opel'], ['سمارت', 'Smart'],
            ['بيجو', 'Peugeot'], ['رينو', 'Renault'], ['سيتروين', 'Citroën'], ['دي إس', 'DS Automobiles'],
            ['فيات', 'Fiat'], ['ألفا روميو', 'Alfa Romeo'], ['لانسيا', 'Lancia'], ['فيراري', 'Ferrari'], ['لامبورجيني', 'Lamborghini'], ['مازيراتي', 'Maserati'],
            ['سكودا', 'Skoda'], ['سيات', 'SEAT'], ['فولفو', 'Volvo'], ['سعاب', 'Saab'], ['داسيا', 'Dacia'],
            ['لاند روفر', 'Land Rover'], ['رينج روفر', 'Range Rover'], ['جاجوار', 'Jaguar'], ['ميني', 'MINI'], ['بنتلي', 'Bentley'],
            ['رولز رويس', 'Rolls-Royce'], ['أستون مارتن', 'Aston Martin'], ['ماكلارين', 'McLaren'], ['لوتس', 'Lotus'], ['إم جي', 'MG'],
            ['شيري', 'Chery'], ['جيلي', 'Geely'], ['بي واي دي', 'BYD'], ['شانجان', 'Changan'], ['جريت وول', 'Great Wall'],
            ['هافال', 'Haval'], ['جاك', 'JAC'], ['فوتون', 'Foton'], ['دونج فينج', 'Dongfeng'], ['بايك', 'BAIC'],
            ['ماكسوس', 'Maxus'], ['لينك آند كو', 'Lynk & Co'], ['زيكر', 'Zeekr'], ['نيو', 'NIO'], ['هونشي', 'Hongqi'],
            ['جينيسيس', 'Genesis'], ['سانج يونج', 'SsangYong'], ['دايو', 'Daewoo'],
            ['تاتا', 'Tata'], ['ماهيندرا', 'Mahindra'], ['لادا', 'Lada'], ['أوروس', 'Aurus'],
            ['هامر', 'Hummer'], ['بروتون', 'Proton'], ['بيرودوا', 'Perodua'],
        ];

        $now = now();
        $existing = DB::table('car_makes')->pluck('name')->all();
        foreach ($makes as [$ar, $en]) {
            if (! in_array($ar, $existing, true)) {
                DB::table('car_makes')->insert(['name' => $ar, 'name_en' => $en, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                $existing[] = $ar;
            }
        }
        // كل ما هو مكتوب فعلا في بيانات السيارات يُضاف كما هو، حتى لا تفقد أي سيارة شركتها
        foreach (DB::table('cars')->whereNotNull('make')->where('make', '!=', '')->distinct()->pluck('make') as $make) {
            $make = trim($make);
            // قد يطابق اسما إنجليزيا من القائمة (Toyota) فلا يُكرَّر
            $byEnglish = DB::table('car_makes')->whereRaw('LOWER(name_en) = ?', [mb_strtolower($make)])->exists();
            if ($make !== '' && ! in_array($make, $existing, true) && ! $byEnglish) {
                DB::table('car_makes')->insert(['name' => $make, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                $existing[] = $make;
            }
        }

        // الحسابان: يُستعملان إن وُجدا بالاسم في دليل الحسابات، وإلا يُنشآن
        // مصروفات القطع: حساب غير إيرادي اسمه فيه "قطع غيار"؛ والخصم المكتسب: حساب إيراد اسمه "خصم مكتسب"
        $partsAccount = DB::table('accounts')
            ->where(fn($q) => $q->where('name', 'like', '%قطع غيار%')->orWhere('name', 'like', '%قطع الغيار%'))
            ->where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'revenue'))
            ->orderBy('id')->value('id')
            ?? DB::table('accounts')->insertGetId(['name' => 'مصروفات قطع غيار', 'type' => 'expense', 'created_at' => $now, 'updated_at' => $now]);
        $discountAccount = DB::table('accounts')->where('name', 'like', '%خصم مكتسب%')->where('type', 'revenue')->orderBy('id')->value('id')
            ?? DB::table('accounts')->insertGetId(['name' => 'خصم مكتسب', 'type' => 'revenue', 'created_at' => $now, 'updated_at' => $now]);

        DB::table('settings')->insert([
            ['key' => 'parts_expense_account_id', 'value' => (string) $partsAccount, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'earned_discount_account_id', 'value' => (string) $discountAccount, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // الصلاحيات: الشركات المصنعة بأسلوب Shield (كل دور يأخذ ما يقابل صلاحيات السيارات)، والإعدادات العامة للمدير العام
        $prefixes = ['view', 'view_any', 'create', 'update', 'restore', 'restore_any', 'replicate', 'reorder', 'delete', 'delete_any', 'force_delete', 'force_delete_any'];
        foreach ($prefixes as $prefix) {
            Permission::findOrCreate("{$prefix}_car::make", 'web');
        }
        Permission::findOrCreate('page_SystemSettings', 'web');
        Permission::findOrCreate('page_MaintenanceReports', 'web');

        foreach (Role::where('guard_name', 'web')->get() as $role) {
            foreach ($prefixes as $prefix) {
                if ($role->name === 'super_admin' || $role->hasPermissionTo("{$prefix}_car")) {
                    $role->givePermissionTo("{$prefix}_car::make");
                }
            }
            if ($role->name === 'super_admin') {
                $role->givePermissionTo('page_SystemSettings');
            }
            if ($role->name === 'super_admin' || $role->hasPermissionTo('view_any_maintenance::record')) {
                $role->givePermissionTo('page_MaintenanceReports');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \Illuminate\Support\Facades\Cache::forget('settings.all');
    }

    public function down(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table) {
            $table->dropColumn(['earned_discount', 'earned_discount_supplier_id']);
        });
        Schema::dropIfExists('car_makes');
        Schema::dropIfExists('settings');
        Permission::where('name', 'like', '%\_car::make')->orWhereIn('name', ['page_SystemSettings', 'page_MaintenanceReports'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
