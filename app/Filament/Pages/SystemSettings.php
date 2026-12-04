<?php

namespace App\Filament\Pages;

use App\Models\Account;
use App\Models\Setting;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** الإعدادات العامة للنظام: تُضاف إليها إعدادات جديدة كلما دعت الحاجة */
class SystemSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $view = 'filament.pages.system-settings';

    protected static ?string $navigationIcon = 'heroicon-o-cog-8-tooth';

    protected static ?string $title = 'الإعدادات العامة';

    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return 'الإعدادات العامة';
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('page_SystemSettings');
    }

    public function mount(): void
    {
        $this->form->fill([
            Setting::PARTS_EXPENSE_ACCOUNT => Setting::partsExpenseAccountId(),
            Setting::EARNED_DISCOUNT_ACCOUNT => Setting::earnedDiscountAccountId(),
            Setting::SERVICE_REVENUE_ACCOUNT => Setting::serviceRevenueAccountId(),
            Setting::MECHANIC_PAYOUT_ACCOUNT => Setting::mechanicPayoutAccountId(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('حسابات تلقائية')
                    ->description('تُستعمل هذه الحسابات تلقائيا دون تدخل المستخدم، وعند تغييرها هنا تتغير في كل العمليات الجديدة.')
                    ->schema([
                        Forms\Components\Select::make(Setting::PARTS_EXPENSE_ACCOUNT)
                            ->label('حساب مصروفات قطع الغيار')
                            ->helperText('يُختار تلقائيا وبلا تعديل في إذن الصرف للمورد (دفع ثمن القطع).')
                            ->options(fn() => Account::query()->forReceipt('expense')->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),

                        Forms\Components\Select::make(Setting::SERVICE_REVENUE_ACCOUNT)
                            ->label('حساب إيرادات الخدمات')
                            ->helperText('يُختار تلقائيا وبلا تعديل في أمر القبض المضاف من أمر الصيانة.')
                            ->options(fn() => Account::query()->where('type', Account::TYPE_REVENUE)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),

                        Forms\Components\Select::make(Setting::MECHANIC_PAYOUT_ACCOUNT)
                            ->label('حساب صرف مستحقات الفنيين')
                            ->helperText('يُختار تلقائيا وبلا تعديل في إذن الصرف للفني.')
                            ->options(fn() => Account::query()->forReceipt('expense')->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),

                        Forms\Components\Select::make(Setting::EARNED_DISCOUNT_ACCOUNT)
                            ->label('حساب الخصم المكتسب')
                            ->helperText('يُحمَّل عليه الخصم الذي يقدمه المورد على فاتورة القطع (يظهر ضمن الإيرادات في التقارير).')
                            ->options(fn() => Account::query()->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ])
                    ->columns(2),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach ([Setting::PARTS_EXPENSE_ACCOUNT, Setting::EARNED_DISCOUNT_ACCOUNT, Setting::SERVICE_REVENUE_ACCOUNT, Setting::MECHANIC_PAYOUT_ACCOUNT] as $key) {
            Setting::put($key, $data[$key] ?? null);
        }

        Notification::make()->title('تم حفظ الإعدادات')->success()->send();
    }
}
