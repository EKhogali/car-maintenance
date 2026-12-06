<?php

namespace App\Filament\Widgets;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Models;
use Filament\Widgets\Widget;

/**
 * بطاقات الوصول السريع في الصفحة الرئيسية، مقسمة إلى أقسام.
 * كل مستخدم يرى فقط البطاقات المسموح له بها، والقسم الفارغ لا يظهر.
 */
class QuickAccessCards extends Widget
{
    protected static string $view = 'filament.widgets.quick-access-cards';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    // البطاقات روابط تنقل، فتظهر مع الصفحة مباشرة بدل التحميل المؤجل
    protected static bool $isLazy = false;

    /** الاسم الذي يظهر في شاشة الأدوار (Shield)؛ لا يُعرض فوق البطاقات */
    protected function getHeading(): string
    {
        return 'بطاقات الوصول السريع';
    }

    /** [القسم => [وصف القسم، أيقونة القسم، البطاقات]]؛ البطاقة: [المورد أو الصفحة، العنوان، الوصف، الأيقونة، العدد] */
    protected function definitions(): array
    {
        return [
            'أوامر الصيانة' => ['استلام السيارات وأوامر الصيانة وطباعتها', 'heroicon-o-wrench-screwdriver', [
                [Resources\MaintenanceRecordResource::class, 'أوامر الصيانة', 'إنشاء ومتابعة أوامر الصيانة والفواتير', 'heroicon-o-wrench-screwdriver', fn() => Models\MaintenanceRecord::count()],
            ]],
            'المشتريات' => ['فواتير المشتريات من الموردين والدفع لهم', 'heroicon-o-shopping-cart', [
                [Resources\PurchaseInvoiceResource::class, 'فواتير المشتريات', 'بنود القطع المشتراة بسعر التكلفة، وإدراجها في أوامر الصيانة، والدفع للمورد', 'heroicon-o-shopping-cart', fn() => Models\PurchaseInvoice::count()],
            ]],
            'الخزينة' => ['أوامر القبض والصرف وتأكيدها وطباعتها', 'heroicon-o-banknotes', [
                [Resources\IncomeReceiptResource::class, 'أوامر القبض', 'استلام دفعات الزبائن وطباعتها', 'heroicon-o-arrow-down-tray', fn() => Models\Treasury::where('type', 'income')->count()],
                [Resources\ExpenseReceiptResource::class, 'أذونات الصرف', 'المصروفات وصرف المبالغ', 'heroicon-o-arrow-up-tray', fn() => Models\Treasury::where('type', 'expense')->count()],
                [Pages\ReceiptReview::class, 'التسويات والتوجيه المحاسبي', 'إيصالات الحساب الوسيط: ربطها بأمر صيانة وتوجيهها إلى حساب', 'heroicon-o-link', null],
                [Resources\AccountResource::class, 'الحسابات', 'دليل الحسابات وأرصدتها الافتتاحية', 'heroicon-o-building-library', fn() => Models\Account::count()],
            ]],
            'التقارير' => ['تقارير قابلة للتصفية والطباعة', 'heroicon-o-chart-bar', [
                [Pages\MaintenanceReports::class, 'تقارير أوامر الصيانة', 'اختر أمر صيانة بالفلاتر ثم اطبع تقريره: مالي، فني، فاتورة الزبون...', 'heroicon-o-document-text', null],
                [Resources\MaintenanceRecordPartResource::class, 'تقرير قطع غيار الأوامر', 'القطع المصروفة على أوامر الصيانة بمورديها وأسعارها وحالة الدفع (للقراءة فقط)', 'heroicon-o-cog', null],
                [Resources\TreasuryResource::class, 'كل حركات الخزينة', 'عرض فقط: القبض والصرف معا في قائمة واحدة بكل الأعمدة القابلة للإظهار', 'heroicon-o-banknotes', null],
                [Pages\RevenueReport::class, 'إيراد الخدمات ومكسب القطع', 'إيراد الخدمات (بعد الخصم) ومكسب القطع (القيمة المضافة) حسب الفترة والشهر والأمر', 'heroicon-o-presentation-chart-line', null],
                [Pages\FinancialReport::class, 'تقرير الخزينة', 'القبض والصرف والصافي حسب الفترة والحساب، مع الطباعة', 'heroicon-o-chart-pie', null],
                [Pages\AccountStatement::class, 'كشف حركة حساب', 'حركة أي حساب برصيده الافتتاحي ومدينه ودائنه، مع الطباعة', 'heroicon-o-document-chart-bar', null],
                [Pages\PaymentMethodLedger::class, 'حسابات طرق الدفع', 'الأستاذ المساعد للنقدي والصكوك والحوالات والبطاقات', 'heroicon-o-book-open', null],
                [Pages\MechanicStatement::class, 'كشف حساب فني', 'اختر الفني والفترة (من - إلى): المستحق والمدفوع والرصيد، مع الطباعة', 'heroicon-o-user-circle', null],
                [Resources\MechanicResource::class, 'تقارير الفنيين', 'تقرير فترة لكل فني من قائمة الفنيين', 'heroicon-o-document-chart-bar', null],
            ]],
            'البيانات الرئيسية' => ['الزبائن والسيارات والفنيون والقطع والخدمات', 'heroicon-o-circle-stack', [
                [Resources\CustomerResource::class, 'الزبائن', 'بيانات الزبائن وأوامرهم ومدفوعاتهم', 'heroicon-o-users', fn() => Models\Customer::count()],
                [Resources\CarResource::class, 'السيارات', 'سيارات الزبائن ونماذج الاستلام', 'heroicon-o-truck', fn() => Models\Car::count()],
                [Resources\MechanicResource::class, 'الفنيون', 'الفنيون ونسبهم', 'heroicon-o-user-group', fn() => Models\Mechanic::count()],
                [Resources\PartResource::class, 'قطع الغيار', 'دليل القطع وأسعار التكلفة', 'heroicon-o-cog-6-tooth', fn() => Models\Part::count()],
                [Resources\SupplierResource::class, 'الموردون', 'موردو القطع وما اشتُري منهم وما صُرف لهم', 'heroicon-o-building-storefront', fn() => Models\Supplier::count()],
                [Resources\CarMakeResource::class, 'الشركات المصنعة', 'قائمة الشركات المصنعة للسيارات (إضافة وتعديل)', 'heroicon-o-tag', fn() => Models\CarMake::count()],
                [Resources\ServiceTypeResource::class, 'الخدمات', 'أنواع الخدمات وأسعارها', 'heroicon-o-clipboard-document-list', fn() => Models\ServiceType::count()],
                [Resources\ServiceCategoryResource::class, 'تصنيفات الخدمات', 'تجميع الخدمات في تصنيفات', 'heroicon-o-squares-2x2', null],
            ]],
            'الإعدادات' => ['إعدادات النظام العامة', 'heroicon-o-cog-8-tooth', [
                [Resources\ActivityLogResource::class, 'سجل النشاط', 'كل حركات المستخدمين: دخول وخروج وفتح شاشات وإضافة وإيصالات وتقارير، مع فلاتر وحذف السجلات القديمة', 'heroicon-o-clipboard-document-list', null],
                [Pages\SystemSettings::class, 'الإعدادات العامة', 'الحسابات التلقائية: مصروفات قطع الغيار والخصم المكتسب', 'heroicon-o-cog-8-tooth', null],
            ]],
            'المساعدة' => ['شرح استخدام النظام خطوة بخطوة', 'heroicon-o-question-mark-circle', [
                [Pages\UserGuide::class, 'دليل المستخدم', 'كيف تستخدم كل شاشة في النظام', 'heroicon-o-book-open', null],
            ]],
        ];
    }

    public function getSections(): array
    {
        $sections = [];

        foreach ($this->definitions() as $title => [$description, $icon, $cards]) {
            $visible = collect($cards)
                ->filter(fn($c) => is_subclass_of($c[0], \Filament\Resources\Resource::class)
                    ? $c[0]::canViewAny()
                    : $c[0]::canAccess())
                ->map(function ($c) {
                    $isResource = is_subclass_of($c[0], \Filament\Resources\Resource::class);

                    return [
                        'url' => $isResource ? $c[0]::getUrl('index') : $c[0]::getUrl(),
                        'title' => $c[1],
                        'description' => $c[2],
                        'icon' => $c[3],
                        'count' => $c[4] ? $c[4]() : null,
                        'create' => $isResource && $c[0]::canCreate() && $c[0]::hasPage('create') ? $c[0]::getUrl('create') : null,
                    ];
                })
                ->values()
                ->all();

            if ($visible) {
                $sections[] = ['title' => $title, 'description' => $description, 'icon' => $icon, 'cards' => $visible];
            }
        }

        return $sections;
    }
}
