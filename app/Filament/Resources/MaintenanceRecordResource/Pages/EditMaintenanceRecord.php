<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Pages;

use App\Filament\Actions\PagePrintAction;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Filament\Resources\MaintenanceRecordResource\Widgets\MaintenanceRecordStats;
use App\Models\Account;
use App\Models\MaintenanceRecordPart;
use App\Models\Setting;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditMaintenanceRecord extends EditRecord
{
    protected static string $resource = MaintenanceRecordResource::class;

    /** أحداث أزرار البطاقات (الأزرار نفسها مخفية في الرأس، وتُفتح نوافذها من البطاقات) */
    protected $listeners = [
        'paySupplierFromCard' => 'openPaySupplierModal',
        'earnedDiscountFromCard' => 'openEarnedDiscountModal',
    ];

    public function openPaySupplierModal(): void
    {
        $this->mountAction('pay_supplier');
    }

    public function openEarnedDiscountModal(): void
    {
        $this->mountAction('earned_discount');
    }

    /** تبويب "قطع الغيار" (التكلفة والزيادة والمورد) يظهر بجانب بيانات الأمر بدل أسفل الصفحة حتى لا يُفقد */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'بيانات أمر الصيانة';
    }

    /** بطاقات الأرقام أعلى أمر العمل (قيمة العمل، المدفوع، المتبقي، الخدمات، القطع، الإيصالات...) */
    protected function getHeaderWidgets(): array
    {
        return [MaintenanceRecordStats::class, \App\Filament\Resources\MaintenanceRecordResource\Widgets\OrderEntityCards::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    /** بعد حفظ بيانات الأمر (الخصم، الفني، النسبة...) تُعاد الإجماليات من الخدمات والقطع وتتحدث البطاقات */
    protected function afterSave(): void
    {
        $this->getRecord()->refresh()->recalculateTotals();
        $this->dispatch('refreshOrderStats');
    }

    /** أزرار: الزبون، إضافة دفعة، فاتورة الزبون، والموردون (فاتورة كل مورد، ودفعة لمورد بالقطع المختارة) */
    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $customer = $record->car?->customer;

        return [
            Actions\Action::make('go_customer')
                ->label($customer ? 'الزبون: ' . $customer->name : 'الزبون')
                ->icon('heroicon-o-user')
                ->color('gray')
                ->outlined()
                ->visible(fn() => $customer && auth()->user()?->can('view_any_customer'))
                ->url(fn() => CustomerResource::getUrl('edit', ['record' => $customer])),

            // استلام دفعة وصرف للفني ودفعة لمورد وخصم مكتسب: أزرارها داخل بطاقات الأمر أعلى الصفحة

            // فاتورة الزبون: الأرقام التي تعطيها الشركة للزبون (أسعار البيع، بلا تكلفة الشراء)
            PagePrintAction::make('customer_invoice')
                ->label('فاتورة الزبون')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->content(fn() => view('customer-invoice', ['record' => $this->getRecord()])),

            Actions\ActionGroup::make(\App\Filament\Actions\ShareDocumentActions::make(fn() => \App\Filament\Actions\ShareDocumentActions::invoiceInfo($this->getRecord()->loadMissing('car.customer'))))
                ->label('إرسال الفاتورة')
                ->icon('heroicon-o-paper-airplane')
                ->button()
                ->color('gray'),

            // الخصم المكتسب: خصم يقدمه المورد على فاتورة القطع (يُحمَّل على حساب الخصم المكتسب ويظهر ضمن الإيرادات)
            Actions\Action::make('earned_discount')
                ->label('إضافة خصم مكتسب')
                ->icon('heroicon-o-receipt-percent')
                ->color('success')
                ->extraAttributes(['style' => 'display:none'])
                ->visible(fn() => ! $record->isClosed())
                ->modalHeading('خصم مكتسب من المورد')
                ->modalDescription('مثال: فاتورة القطع من المورد 1500 وقدّم المورد خصما 100: تبقى القطع 1500 كما هي، ويُثبَّت الخصم 100 كإيراد مكتسب.')
                ->fillForm(fn() => [
                    'supplier_id' => $record->earned_discount_supplier_id,
                    'amount' => (float) $record->earned_discount ?: null,
                ])
                ->form([
                    Forms\Components\Select::make('supplier_id')
                        ->label('المورد')
                        ->options(fn() => Supplier::orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required(),
                    Forms\Components\TextInput::make('amount')
                        ->label('قيمة الخصم المكتسب')
                        ->numeric()
                        ->minValue(0)
                        ->prefix('د.ل')
                        ->required(),
                ])
                ->action(function (array $data) use ($record) {
                    $record->update([
                        'earned_discount' => $data['amount'],
                        'earned_discount_supplier_id' => $data['supplier_id'],
                    ]);
                    Notification::make()->title('سُجّل الخصم المكتسب')->success()->send();
                    $this->refreshFormData(['earned_discount', 'earned_discount_supplier_id']);
                    $this->dispatch('refreshOrderStats');
                }),

            // احتساب / إعادة احتساب أتعاب الفني واستحقاقه (يتم تلقائيا أيضا عند كل تغيير؛ الزر لإعادة الاحتساب بعد تغيير النسبة مثلا)
            Actions\Action::make('recompute_accrual')
                ->label('احتساب استحقاق الفني')
                ->icon('heroicon-o-calculator')
                ->color('gray')
                ->visible(fn() => $record->mechanic_id && ! $record->isClosed())
                ->requiresConfirmation()
                ->modalHeading('احتساب / إعادة احتساب استحقاق الفني')
                ->modalDescription('تُعاد أتعاب الفني من الخدمات والخصم والنسبة الحالية، ويُثبَّت الاستحقاق بتاريخ أمر القبض الذي غطّى نصيبه (أو يُلغى إن لم يعد مغطّى).')
                ->action(function () use ($record) {
                    $accrual = $record->refresh()->recomputeMechanicAccrual();
                    Notification::make()
                        ->title($accrual ? 'استحق الفني ' . Fmt::money($accrual->amount) . ' د.ل بتاريخ ' . Fmt::date($accrual->accrued_on) : 'لم يستحق الفني بعد: المحصَّل لا يغطي نصيبه')
                        ->success()->send();
                    $this->refreshFormData(['mechanic_pct']);
                    $this->dispatch('refreshOrderStats');
                }),

            // إقفال/ترحيل الأمر: بعده لا يُعدَّل الأمر ولا يُعاد احتساب استحقاق الفني
            Actions\Action::make('close_order')
                ->label('إقفال / ترحيل الأمر')
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->outlined()
                ->visible(fn() => ! $record->isClosed() && auth()->user()?->can('close_maintenance::record'))
                ->requiresConfirmation()
                ->modalHeading('إقفال الأمر')
                ->modalDescription('تُحسب الأتعاب والاستحقاق آخر مرة ثم يُقفل الأمر: لا يمكن تعديل خدماته وقطعه وخصمه ولا إعادة احتساب الفني. يستطيع فتحه من يملك صلاحية إعادة الفتح.')
                ->action(function () use ($record) {
                    $record->refresh()->close();
                    Notification::make()->title('أُقفل الأمر')->success()->send();
                    $this->redirect(MaintenanceRecordResource::getUrl('edit', ['record' => $record]));
                }),

            Actions\Action::make('reopen_order')
                ->label('إعادة فتح الأمر')
                ->icon('heroicon-o-lock-open')
                ->color('warning')
                ->outlined()
                ->visible(fn() => $record->isClosed() && auth()->user()?->can('reopen_maintenance::record'))
                ->requiresConfirmation()
                ->action(function () use ($record) {
                    $record->refresh()->reopen();
                    Notification::make()->title('أُعيد فتح الأمر')->success()->send();
                    $this->redirect(MaintenanceRecordResource::getUrl('edit', ['record' => $record]));
                }),

            $this->paySupplierAction(),

            ...$this->supplierActions(),
        ];
    }

    /** طباعة قطع الغيار المشتراة من كل مورد على حدة، بترويسة فيها بيانات أمر الصيانة */
    protected function supplierActions(): array
    {
        $record = $this->getRecord();
        $actions = [];

        foreach ($record->suppliers() as $supplier) {
            $actions[] = PagePrintAction::make('supplier_invoice_' . $supplier->id)
                ->label('طباعة قطع المورد: ' . $supplier->name)
                ->icon('heroicon-o-printer')
                ->content(fn() => view('supplier-invoice', [
                    'order' => $record->loadMissing('car.customer'),
                    'supplier' => $supplier,
                    'lines' => $record->partUsages()->with(['part', 'supplierReceipt'])->where('supplier_id', $supplier->id)->get(),
                    'paid' => $supplier->paidTotal($record->id),
                ]));
        }

        return $actions ? [Actions\ActionGroup::make($actions)->label('طباعة قطع الموردين')->icon('heroicon-o-building-storefront')->button()->color('gray')] : [];
    }

    /**
     * دفعة لمورد: يختار المستخدم المورد فتظهر قطعه غير المدفوعة كخانات اختيار (كلها مختارة مسبقا)،
     * ويظهر إجمالي تكلفة المختار. المبلغ يحسبه النظام ولا يُكتب يدويا.
     * يُنشأ إذن صرف (مسودة) بالمبلغ، وتُعلَّم القطع المختارة "مدفوعة للمورد" وترتبط بالإيصال.
     */
    protected function paySupplierAction(): Actions\Action
    {
        $record = $this->getRecord();

        $unpaidLines = fn($supplierId) => $supplierId
            ? $record->partUsages()->with('part')->where('supplier_id', $supplierId)->unpaidToSupplier()->orderBy('id')->get()
            : collect();

        $lineLabel = fn(MaintenanceRecordPart $l) => sprintf(
            '%s — الكمية %s × %s = %s د.ل',
            $l->part?->name ?? $l->part_name ?? 'قطعة',
            (float) $l->quantity + 0,
            Fmt::money($l->cost_price ?? $l->unit_price),
            Fmt::money($l->costTotal()),
        );

        $selectedTotal = fn(?array $ids) => round((float) MaintenanceRecordPart::query()
            ->where('maintenance_record_id', $record->id)
            ->whereIn('id', $ids ?: [0])
            ->unpaidToSupplier()
            ->get()
            ->sum(fn($l) => $l->costTotal()), 3);

        return Actions\Action::make('pay_supplier')
            ->label('دفعة لمورد')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('warning')
            ->extraAttributes(['style' => 'display:none']) // يُفتح من بطاقة "إجمالي المصروفات"
            ->visible(fn() => auth()->user()?->can('create_treasury') && ! $record->isClosed() && $record->partUsages()->whereNotNull('supplier_id')->exists())
            ->modalHeading('دفعة لمورد من قيمة قطع الغيار')
            ->modalDescription('اختر المورد ثم القطع التي تريد دفع ثمنها. المبلغ = مجموع تكلفة القطع المختارة، ولا يُكتب يدويا. يُنشأ إذن صرف (مسودة) تؤكده ثم تطبعه.')
            ->modalWidth('2xl')
            ->form([
                Forms\Components\Select::make('supplier_id')
                    ->label('المورد')
                    ->options(fn() => $record->suppliers()->pluck('name', 'id'))
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn($state, callable $set) => $set('lines', $unpaidLines($state)->pluck('id')->map(fn($id) => (string) $id)->all())),

                Forms\Components\CheckboxList::make('lines')
                    ->label('قطع الغيار غير المدفوعة لهذا المورد')
                    ->options(fn(callable $get) => $unpaidLines($get('supplier_id'))->mapWithKeys(fn($l) => [$l->id => $lineLabel($l)])->all())
                    ->visible(fn(callable $get) => filled($get('supplier_id')))
                    ->bulkToggleable()
                    ->live()
                    ->required()
                    ->validationMessages(['required' => 'اختر قطعة واحدة على الأقل'])
                    ->helperText(fn(callable $get) => filled($get('supplier_id')) && $unpaidLines($get('supplier_id'))->isEmpty()
                        ? 'كل قطع هذا المورد في هذا الأمر مدفوعة.'
                        : null),

                Forms\Components\Placeholder::make('total')
                    ->label('إجمالي التكلفة (مبلغ الدفعة)')
                    ->content(fn(callable $get) => Fmt::money($selectedTotal($get('lines'))) . ' د.ل'),

                // الحساب تلقائي من الإعدادات العامة (مصروفات قطع الغيار) ولا يختاره المستخدم
                Forms\Components\Placeholder::make('account_info')
                    ->label('الحساب')
                    ->content(fn() => Account::find(Setting::partsExpenseAccountId())?->name ?? 'لم يُحدَّد حساب مصروفات قطع الغيار في الإعدادات العامة'),

                Forms\Components\Select::make('method')
                    ->label('طريقة الدفع')
                    ->options(Treasury::PAYMENT_SPLIT)
                    ->default('cash_amount')
                    ->required(),
            ])
            ->modalSubmitActionLabel('دفع')
            ->action(function (array $data) use ($record, $selectedTotal) {
                $supplier = Supplier::findOrFail($data['supplier_id']);
                if (! Setting::partsExpenseAccountId()) {
                    Notification::make()->title('حدّد حساب مصروفات قطع الغيار في الإعدادات العامة أولا')->danger()->send();

                    return;
                }

                try {
                $receipt = DB::transaction(function () use ($data, $record, $supplier, $selectedTotal) {
                    // يُعاد الحساب لحظة الضغط من القطع غير المدفوعة فقط، فلا تُدفع قطعة مرتين
                    $lines = MaintenanceRecordPart::query()
                        ->where('maintenance_record_id', $record->id)
                        ->where('supplier_id', $supplier->id)
                        ->whereIn('id', $data['lines'] ?: [0])
                        ->unpaidToSupplier()
                        ->lockForUpdate()
                        ->get();

                    $amount = round((float) $lines->sum(fn($l) => $l->costTotal()), 3);
                    if ($lines->isEmpty() || $amount <= 0) {
                        return null;
                    }

                    $receipt = Treasury::create([
                        'type' => 'expense',
                        'account_id' => Setting::partsExpenseAccountId(),
                        'maintenance_record_id' => $record->id,
                        'supplier_id' => $supplier->id,
                        'amount' => $amount,
                        $data['method'] => $amount,
                        'transaction_date' => now()->toDateString(),
                        // "وذلك عن" تُترك فارغة ليكتبها المستخدم يدويا
                    ]);

                    MaintenanceRecordPart::whereIn('id', $lines->pluck('id'))->update(['supplier_receipt_id' => $receipt->id]);
                    // القطع التي جاءت من فاتورة مشتريات: يُعلَّم بندها في الفاتورة مدفوعا أيضا
                    \App\Models\PurchaseInvoiceLine::whereIn('maintenance_record_part_id', $lines->pluck('id'))->update(['supplier_receipt_id' => $receipt->id]);

                    return $receipt;
                });
                } catch (\Illuminate\Validation\ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }

                if (! $receipt) {
                    Notification::make()->title('لا توجد قطع غير مدفوعة في اختيارك')->warning()->send();

                    return;
                }

                Notification::make()->title('أُنشئ إذن الصرف (مسودة، يأخذ رقمه عند الاعتماد)، اكتب "وذلك عن" ثم أكّده واطبعه')->success()->send();
                $this->redirect(ExpenseReceiptResource::getUrl('edit', ['record' => $receipt]));
            });
    }
}
