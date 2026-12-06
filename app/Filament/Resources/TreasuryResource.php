<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TreasuryResource\Pages;
use App\Models\Account;
use App\Models\MaintenanceRecord;
use App\Models\ReceiptType;
use App\Models\Setting;
use App\Models\Treasury;
use BezhanSalleh\FilamentShield\Contracts\HasShieldPermissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use App\Filament\Actions\TrackedHtml2MediaAction;

class TreasuryResource extends Resource implements HasShieldPermissions
{
    protected static ?string $model = Treasury::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    /** "كل حركات الخزينة" للعرض فقط: لا إضافة ولا تعديل (يتم ذلك من أوامر القبض وأذونات الصرف) */
    public static function canCreate(): bool
    {
        return static::receiptType() !== null && parent::canCreate();
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::receiptType() !== null && parent::canEdit($record);
    }

    /** null = كل الحركات، 'income' = أوامر القبض، 'expense' = أذونات الصرف */
    public static function receiptType(): ?string
    {
        return null;
    }

    public static function getPermissionPrefixes(): array
    {
        return [
            'view', 'view_any', 'create', 'update', 'restore', 'restore_any', 'replicate',
            'reorder', 'delete', 'delete_any', 'force_delete', 'force_delete_any',
            'confirm', 'cancel', 'unconfirm', 'change_date',
        ];
    }

    /** تعديل تاريخ الإيصال مسموح فقط لمن يملك صلاحية change_date_treasury؛ غيره يأخذ تاريخ اليوم تلقائيا */
    public static function canChangeDate(): bool
    {
        return (bool) auth()->user()?->can('change_date_treasury');
    }

    /**
     * زر "طباعة الإيصال" للمسودة: يظهر في نفس مكان زر الطباعة حتى لا يبحث عنه المستخدم.
     * - من يملك صلاحية التأكيد: يرى "تأكيد وطباعة" فيُؤكَّد الإيصال ثم تُفتح نافذة الطباعة مباشرة.
     * - غيره: رسالة واضحة بأن الإيصال يحتاج تأكيدا من صاحب الصلاحية قبل الطباعة.
     * يعمل مع أزرار الجدول وأزرار رأس صفحة الإيصال (الاثنان يمرران الإيصال باسم $record).
     */
    public static function configureDraftPrintAction($action): mixed
    {
        return $action
            ->label('طباعة الإيصال')
            ->icon('heroicon-o-printer')
            ->color('gray')
            ->visible(fn(?Treasury $record) => $record?->status === Treasury::STATUS_DRAFT && ! $record->canPrintDraft())
            ->modalIcon('heroicon-o-printer')
            ->modalHeading('الإيصال ما زال مسودة')
            ->modalDescription(fn(?Treasury $record) => Gate::allows('confirm', $record)
                ? 'لا يُطبع الإيصال قبل تأكيده. اضغط "تأكيد وطباعة" لتأكيده وفتح نافذة الطباعة مباشرة. بعد التأكيد لا يمكن تعديل الإيصال أو حذفه.'
                : 'لا يُطبع الإيصال قبل تأكيده، وحسابك لا يملك صلاحية التأكيد. اطلب من صاحب صلاحية "تأكيد الإيصال" تأكيده ثم اطبعه.')
            ->modalWidth('md')
            ->modalSubmitActionLabel('تأكيد وطباعة')
            ->modalSubmitAction(fn($action, ?Treasury $record) => Gate::allows('confirm', $record) ? $action->color('success') : false)
            ->modalCancelActionLabel('إغلاق')
            ->action(function (Treasury $record, $livewire) {
                abort_unless(Gate::allows('confirm', $record), 403);
                $record->confirm();
                Notification::make()->title('تم تأكيد الإيصال')->success()->send();

                // صفحة العرض تفتح نافذة الطباعة تلقائيا عند ?print=1
                $livewire->redirect(static::getUrl('view', ['record' => $record, 'print' => 1]));
            });
    }

    /**
     * هل يظهر حقل "أمر الصيانة" في النموذج؟ في أمر القبض لا يظهر:
     * الإيصال المضاف من داخل أمر الصيانة يرتبط به تلقائيا، والمضاف من شاشة الإيصالات لا يرتبط بأمر.
     */
    public static function showsMaintenanceRecordField(): bool
    {
        return static::receiptType() !== 'income';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['account', 'receiptType', 'maintenanceRecord.car.customer'])
            ->when(static::receiptType(), fn(Builder $q, $type) => $q->where('type', $type));
    }

    /**
     * توزيع المبلغ على طرق الدفع بالترتيب: نقدي ← حوالة ← بطاقة ← صك.
     * عند تغيير خانة، يذهب الباقي تلقائيا إلى الخانة التي تليها وتُصفَّر ما بعدها.
     */
    protected static function redistribute(?string $changed, callable $get, callable $set): void
    {
        $fields = array_keys(Treasury::PAYMENT_SPLIT);
        $amount = (float) ($get('amount') ?: 0);

        if ($changed === null) {
            $set('cash_amount', $amount);
            foreach (array_slice($fields, 1) as $f) {
                $set($f, 0);
            }
            return;
        }

        $i = array_search($changed, $fields, true);
        if ($i === false || $i === count($fields) - 1) {
            return;
        }

        $used = 0;
        foreach (array_slice($fields, 0, $i + 1) as $f) {
            $used += (float) ($get($f) ?: 0);
        }

        $set($fields[$i + 1], round(max(0, $amount - $used), 3));
        foreach (array_slice($fields, $i + 2) as $f) {
            $set($f, 0);
        }
    }

    /** السقف المسموح للإيصال الجاري تحريره (من الحالة الحالية للنموذج) */
    public static function currentAllowance(callable $get, ?Treasury $record): ?array
    {
        $type = static::receiptType() ?? $get('type');
        $orderId = $get('maintenance_record_id') ?: ($record?->maintenance_record_id);

        return Treasury::allowance($type, $orderId, $get('supplier_id'), $get('mechanic_id'), $record?->purchase_invoice_id, $record?->id);
    }

    /** المتبقي للمورد = ما اشتُري منه − ما صُرف له (في الأمر المحدد أو في كل الأوامر) */
    public static function supplierRemaining(int $supplierId, ?int $orderId = null): float
    {
        $supplier = \App\Models\Supplier::find($supplierId);

        return $supplier ? round($supplier->purchasesTotal($orderId) - $supplier->paidTotal($orderId), 3) : 0.0;
    }

    /** الحساب الذي يفرضه النظام من الإعدادات العامة في هذا الإيصال (أو null إن كان الاختيار حرا) */
    public static function lockedAccount(callable $get): ?int
    {
        return Treasury::lockedAccountId(
            static::receiptType() ?? $get('type'),
            $get('supplier_id'),
            $get('mechanic_id'),
            $get('maintenance_record_id'),
        );
    }

    public static function lockedToPartsAccount(callable $get): bool
    {
        return static::lockedAccount($get) !== null;
    }

    public static function maintenanceRecordLabel(?MaintenanceRecord $r): ?string
    {
        if (!$r) {
            return null;
        }

        return sprintf(
            '#%s — %s — %s — %s',
            $r->id,
            $r->car?->license_plate ?? '-',
            $r->car?->make ?? '-',
            $r->car?->customer?->name ?? '-',
        );
    }

    public static function form(Form $form): Form
    {
        $splitInputs = [];
        foreach (Treasury::PAYMENT_SPLIT as $field => $label) {
            $splitInputs[] = Forms\Components\TextInput::make($field)
                ->label($label)
                ->numeric()
                ->minValue(0)
                ->default(0)
                ->prefix('د.ل')
                ->live(onBlur: true)
                ->afterStateUpdated(fn(callable $get, callable $set) => static::redistribute($field, $get, $set));
        }

        return $form->schema([
            Forms\Components\Section::make('بيانات الإيصال')
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('auto_receipt_no')
                        ->label('الرقم التسلسلي')
                        ->content(fn($record) => $record?->display_no ?? 'يُعطى عند اعتماد الإيصال'),

                    Forms\Components\Placeholder::make('status_label')
                        ->label('الحالة')
                        ->content(fn($record) => Treasury::statusLabels()[$record?->status ?? Treasury::STATUS_DRAFT]),

                    // الرقم اليدوي أوقف (لا يظهر في أي مكان)؛ العمود باق في القاعدة بقيمه القديمة دون حذف

                    // التاريخ يُكتب كتابة (سنة/شهر/يوم) بدل اختياره من التقويم، ويُحفظ في القاعدة بصيغة Y-m-d كما كان.
                    // يُملأ تلقائيا بتاريخ اليوم، وللقراءة فقط إلا لمن يملك صلاحية "تعديل تاريخ الإيصال"
                    // (والصفحات تفرض ذلك عند الحفظ أيضا، انظر CreateTreasury وEditTreasury)
                    Forms\Components\TextInput::make('transaction_date')
                        ->label('تاريخ المعاملة')
                        ->placeholder('سنة/شهر/يوم  مثال: 2026/11/21')
                        ->mask('9999/99/99')
                        ->default(fn() => now()->format('Y/m/d'))
                        ->readOnly(fn() => !static::canChangeDate())
                        ->helperText(fn() => static::canChangeDate() ? null : 'يُسجَّل تاريخ اليوم تلقائيا')
                        ->required()
                        ->rule('date_format:Y/m/d')
                        ->validationMessages(['date_format' => 'اكتب التاريخ بالصيغة سنة/شهر/يوم، مثل 2026/11/21'])
                        ->formatStateUsing(function ($state) {
                            if (blank($state)) {
                                return null;
                            }
                            try {
                                return \Carbon\Carbon::parse($state)->format('Y/m/d');
                            } catch (\Throwable $e) {
                                return $state;
                            }
                        })
                        ->dehydrateStateUsing(fn($state) => filled($state)
                            ? \Carbon\Carbon::createFromFormat('Y/m/d', $state)->format('Y-m-d')
                            : null),

                    static::receiptType()
                        ? Forms\Components\Hidden::make('type')->default(static::receiptType())
                        : Forms\Components\Select::make('type')
                            ->label(__('treasury.type'))
                            ->options([
                                'income' => __('treasury.income'),
                                'expense' => __('treasury.expense'),
                            ])
                            ->live()
                            ->required(),

                    // نوع أمر القبض (جدول جانبي قابل للزيادة من شاشة "أنواع أمر القبض").
                    // الإيصال المضاف من داخل أمر الصيانة يأخذ "إيراد خدمة (أمر عمل)" تلقائيا.
                    // الحقل مخفي: من أمر الصيانة "إيراد خدمة"، وغير ذلك "إيرادات أخرى"
                    Forms\Components\Hidden::make('receipt_type_id')
                        ->default(fn() => request()->query('maintenance_record_id')
                            ? ReceiptType::SERVICE_REVENUE_ID
                            : (ReceiptType::where('name', 'إيرادات أخرى')->value('id') ?? ReceiptType::SERVICE_REVENUE_ID))
                        ->visible(fn(callable $get) => (static::receiptType() ?? $get('type')) === 'income'),

                    // الحساب: أمر القبض لا يقبل إلا حسابات من نوع "إيراد" في دليل الحسابات،
                    // وإذن الصرف لا يقبل حسابات الإيراد. إن لم يوجد الحساب يُضاف من هنا مباشرة (لمن يملك صلاحية إضافة الحسابات).
                    Forms\Components\Select::make('account_id')
                        ->label(__('treasury.account'))
                        ->relationship('account', 'name', fn(Builder $query, callable $get) => $query
                            ->forReceipt(static::receiptType() ?? $get('type'))
                            ->orderBy('name'))
                        ->getOptionLabelUsing(fn($value) => Account::find($value)?->name)
                        ->searchable()
                        ->preload()
                        // قبض بلا أمر صيانة: يمكن ترك الحساب فارغا فيُحمَّل على الحساب الوسيط (من الإعدادات العامة)
                        ->required(fn(callable $get) => ! (
                            (static::receiptType() ?? $get('type')) === 'income' && blank($get('maintenance_record_id')) && Setting::intermediateAccountId()
                        ))
                        // الصرف لمورد: الحساب تلقائي (مصروفات قطع الغيار من الإعدادات العامة) وغير قابل للتعديل
                        ->disabled(fn(callable $get) => static::lockedToPartsAccount($get))
                        ->dehydrated(true)
                        ->default(fn() => static::lockedAccount(fn($k) => match ($k) {
                            'type' => static::receiptType(),
                            default => request()->query($k),
                        }))
                        ->helperText(fn(callable $get) => static::lockedToPartsAccount($get)
                            ? 'الحساب يحدده النظام تلقائيا من الإعدادات العامة ولا يمكن تغييره (إيرادات الخدمات / مصروفات قطع الغيار / مستحقات الفنيين).'
                            : ((static::receiptType() ?? $get('type')) === 'income'
                                ? (blank($get('maintenance_record_id')) && Setting::intermediateAccountId()
                                    ? 'اتركه فارغا ليُحمَّل الإيصال على الحساب الوسيط (' . (Account::find(Setting::intermediateAccountId())?->name) . ') إلى أن يربطه المراجع المالي بأمر صيانة، أو اختر حسابا.'
                                    : 'تظهر هنا حسابات الإيراد فقط (حسب نوع الحساب في دليل الحسابات).')
                                : null))
                        ->rule(fn(callable $get, ?Treasury $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            $type = static::receiptType() ?? $get('type');
                            // الإيصالات القديمة تبقى بحسابها كما هو ما لم يُغيَّر
                            if ($record && (int) $record->account_id === (int) $value) {
                                return;
                            }
                            if ($value && $type && ! Account::query()->forReceipt($type)->whereKey($value)->exists()) {
                                $fail($type === 'income'
                                    ? 'أمر القبض يقبل حسابات الإيراد فقط.'
                                    : 'لا يمكن استعمال حساب إيراد في إذن الصرف.');
                            }
                        })
                        ->createOptionForm(fn(callable $get) => AccountResource::fields(static::receiptType() ?? $get('type')))
                        ->createOptionAction(fn(Forms\Components\Actions\Action $action) => $action
                            ->modalHeading('إضافة حساب')
                            ->visible(fn() => (bool) auth()->user()?->can('create', Account::class))),

                    // قبض بلا أمر صيانة: يُسجَّل الزبون المسدِّد ليربطه المراجع لاحقا بأمر محدد
                    Forms\Components\Select::make('customer_id')
                        ->label('الزبون (المسدِّد)')
                        ->relationship('customer', 'name')
                        ->searchable()
                        ->preload()
                        ->visible(fn(callable $get) => (static::receiptType() ?? $get('type')) === 'income' && blank($get('maintenance_record_id')) && static::receiptType() === 'income')
                        ->helperText('زبون يسدد قيمة متأخرة أو دفعة غير مرتبطة بأمر؟ اختره هنا، وسيربط المراجع المالي الإيصال بأمر الصيانة لاحقا.'),

                    // أمر القبض: رقم الأمر لا يظهر كحقل؛ يُؤخذ من الرابط عند الإضافة من داخل أمر الصيانة
                    Forms\Components\Hidden::make('maintenance_record_id')
                        ->rule(fn() => function (string $attribute, $value, \Closure $fail) {
                            if ($value && MaintenanceRecord::whereKey($value)->whereNotNull('closed_at')->exists()) {
                                $fail('أمر الصيانة مقفل: لا تُضاف إيصالات مرتبطة به. سجّل إيصالا بلا أمر (يُحمَّل على الحساب الوسيط) ليربطه المراجع لاحقا.');
                            }
                        })
                        ->default(fn() => request()->query('maintenance_record_id'))
                        ->visible(fn() => !static::showsMaintenanceRecordField()),

                    Forms\Components\Placeholder::make('linked_order')
                        ->label('أمر الصيانة المرتبط')
                        ->content(fn($record, callable $get) => static::maintenanceRecordLabel(
                            MaintenanceRecord::with('car.customer')->find($get('maintenance_record_id'))
                        ))
                        ->visible(fn(callable $get) => !static::showsMaintenanceRecordField() && filled($get('maintenance_record_id')))
                        ->columnSpanFull(),

                    // ربط الإيصال بأمر صيانة: بحث برقم الأمر أو اللوحة أو الماركة أو اسم الزبون أو هاتفه
                    Forms\Components\Select::make('maintenance_record_id')
                        ->visible(fn() => static::showsMaintenanceRecordField())
                        ->label('أمر الصيانة')
                        ->placeholder('ابحث برقم الأمر أو اللوحة أو اسم الزبون أو هاتفه')
                        ->searchable()
                        ->default(fn() => request()->query('maintenance_record_id')
                            ?? (request()->query('customer_id')
                                ? MaintenanceRecord::whereHas('car', fn($q) => $q->where('customer_id', request()->query('customer_id')))
                                    ->latest('id')->value('id')
                                : null))
                        ->getSearchResultsUsing(function (string $search) {
                            $like = "%{$search}%";
                            return MaintenanceRecord::query()
                                ->with('car.customer')
                                ->where(function (Builder $q) use ($search, $like) {
                                    if (ctype_digit(ltrim($search, '#'))) {
                                        $q->orWhere('id', (int) ltrim($search, '#'));
                                    }
                                    $q->orWhereHas('car', fn($c) => $c->where('license_plate', 'like', $like)
                                        ->orWhere('make', 'like', $like)
                                        ->orWhere('vin', 'like', $like))
                                        ->orWhereHas('car.customer', fn($c) => $c->where('name', 'like', $like)
                                            ->orWhere('phone', 'like', $like));
                                })
                                ->latest('id')
                                ->limit(30)
                                ->get()
                                ->mapWithKeys(fn($r) => [$r->id => static::maintenanceRecordLabel($r)]);
                        })
                        ->getOptionLabelUsing(fn($value) => static::maintenanceRecordLabel(
                            MaintenanceRecord::with('car.customer')->find($value)
                        ))
                        ->columnSpanFull(),

                    // إذن الصرف قد يكون لمورد (قيمة قطع) أو لفني (صرف مستحقاته)
                    Forms\Components\Select::make('supplier_id')
                        ->label('المورد')
                        ->relationship('supplier', 'name')
                        ->searchable()
                        ->preload()
                        ->default(fn() => request()->query('supplier_id'))
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set, callable $get) {
                            // اختيار مورد يثبّت حساب مصروفات قطع الغيار تلقائيا
                            if (filled($state) && ($acc = Setting::partsExpenseAccountId())) {
                                $set('account_id', $acc);
                            }
                        })
                        // الصرف للفني لا يظهر فيه المورد
                        ->visible(fn(callable $get) => static::receiptType() !== 'income' && blank($get('mechanic_id'))),

                    Forms\Components\Select::make('mechanic_id')
                        ->label('الفني (صرف مستحقات)')
                        ->relationship('mechanic', 'name')
                        ->searchable()
                        ->preload()
                        ->default(fn() => request()->query('mechanic_id'))
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set, callable $get) {
                            // اختيار فني (بلا مورد) يثبّت حساب صرف مستحقات الفنيين تلقائيا
                            if (filled($state) && blank($get('supplier_id')) && ($acc = Setting::mechanicPayoutAccountId())) {
                                $set('account_id', $acc);
                            }
                        })
                        ->visible(fn(callable $get) => static::receiptType() !== 'income' && blank($get('supplier_id'))),

                    // "وذلك عن": سبب القيمة، يظهر في الإيصال المطبوع تحت التفقيط
                    Forms\Components\TextInput::make('purpose')
                        ->label('وذلك عن')
                        // من أمر الصيانة: "إيرادات خدمة صيانة" مع إمكانية تعديل النص
                        ->default(fn() => (static::receiptType() === 'income' && request()->query('maintenance_record_id')) ? 'إيرادات خدمة صيانة' : null)
                        ->placeholder('مثال: دفعة من قيمة صيانة السيارة / ثمن قطع غيار')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),

                    Forms\Components\Textarea::make('note')->label(__('treasury.note'))->columnSpanFull(),
                ]),

            Forms\Components\Section::make('المبلغ وطريقة الدفع')
                ->description('يذهب المبلغ كله للنقدي تلقائيا. إن عدلت خانة يذهب الباقي للخانة التي تليها.')
                ->columns(4)
                ->schema([
                    // حقل للقراءة فقط بخلفية ملونة: المتبقي (المستحق) الذي لا يجوز تجاوزه، يتغير باختيار المورد أو الفني
                    Forms\Components\Placeholder::make('allowance_box')
                        ->hiddenLabel()
                        ->visible(fn(callable $get, ?Treasury $record) => static::currentAllowance($get, $record) !== null)
                        ->content(function (callable $get, ?Treasury $record) {
                            $cap = static::currentAllowance($get, $record);
                            $m = fn($v) => \App\Support\Fmt::money($v);
                            $isIncome = (static::receiptType() ?? $get('type')) === 'income';
                            $bg = $isIncome ? '#e8f4fd' : '#fff4e0';
                            $bd = $isIncome ? '#2A7FC0' : '#f59e0b';

                            return new \Illuminate\Support\HtmlString(
                                '<div style="background:' . $bg . ';border:2px solid ' . $bd . ';border-radius:.6rem;padding:.6rem .9rem;line-height:1.8">'
                                . '<div style="font-size:.8rem;color:#475569">' . e($cap['label']) . ' — ' . e($cap['scope']) . '</div>'
                                . '<div style="font-size:1.25rem;font-weight:800;color:#1B2A6B">' . $m($cap['available']) . ' د.ل</div>'
                                . '<div style="font-size:.75rem;color:#64748b">الإجمالي ' . $m($cap['limit']) . ' — المسجَّل سابقا ' . $m($cap['used']) . ' — اكتب في الخانة أدناه المبلغ المطلوب على ألا يزيد عن المتاح.</div>'
                                . '</div>'
                            );
                        })
                        ->columnSpanFull(),

                    Forms\Components\TextInput::make('amount')
                        ->label(__('treasury.amount') . ' الإجمالية')
                        ->numeric()
                        ->minValue(0.01)
                        ->required()
                        ->prefix('د.ل')
                        // أمر قبض من داخل أمر الصيانة: القيمة المقترحة = المتبقي على الزبون، ويعدّلها المستخدم إن دفع الزبون أقل.
                        // الحقل غير تفاعلي (بلا live) حتى لا يضيع أول ضغطة على زر الحفظ عند مغادرته؛
                        // والنقدي يتبع المبلغ تلقائيا عند الحفظ ما لم تُستعمل حوالة أو بطاقة أو صك.
                        ->rule(fn(callable $get, ?Treasury $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            // السقف: لا يزيد المبلغ عن المتاح (مع احتساب كل الإيصالات الأخرى)
                            $cap = static::currentAllowance($get, $record);
                            if ($cap && (float) $value > $cap['available'] + 0.0005) {
                                $fail(Treasury::capMessage($cap, (float) $value));

                                return;
                            }
                            $others = collect(['transfer_amount', 'card_amount', 'cheque_amount'])
                                ->sum(fn($f) => (float) ($get($f) ?: 0));
                            if ($others == 0) {
                                return; // نقدي بالكامل: يتبع المبلغ
                            }
                            $sum = $others + (float) ($get('cash_amount') ?: 0);
                            if (round($sum, 3) !== round((float) $value, 3)) {
                                $fail('مجموع توزيع طرق الدفع (' . number_format($sum, 3) . ') لا يساوي المبلغ (' . number_format((float) $value, 3) . ').');
                            }
                        })
                        ->columnSpanFull(),

                    ...$splitInputs,
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            // الرقم التسلسلي للمعتمد فقط (على طريقة أودو)؛ المسودة بلا رقم
            Tables\Columns\TextColumn::make('serial_no')
                ->label('الرقم التسلسلي')
                ->placeholder('مسودة')
                ->sortable()
                ->searchable(),


            Tables\Columns\TextColumn::make('status')
                ->label('الحالة')
                ->badge()
                ->formatStateUsing(fn($state) => Treasury::statusLabels()[$state] ?? $state)
                ->color(fn($state) => match ($state) {
                    Treasury::STATUS_CONFIRMED => 'success',
                    Treasury::STATUS_CANCELLED => 'danger',
                    default => 'gray',
                }),

            Tables\Columns\TextColumn::make('transaction_date')
                ->label('تاريخ المعاملة')
                ->date()
                ->sortable(),

            Tables\Columns\TextColumn::make('account.name')->label(__('treasury.account')),
            Tables\Columns\TextColumn::make('receiptType.name')
                ->label('نوع أمر القبض')
                ->placeholder('-')
                ->toggleable(isToggledHiddenByDefault: true)
                ->visible(fn() => static::receiptType() !== 'expense'),
            Tables\Columns\TextColumn::make('amount')->label(__('treasury.amount'))
                ->formatStateUsing(fn($state) => \App\Support\Fmt::money($state)),
            Tables\Columns\TextColumn::make('type')
                ->label(__('treasury.type'))
                ->formatStateUsing(fn($state) => __('treasury.' . $state))
                // في "كل حركات الخزينة" يظهر النوع (قبض/صرف) دائما؛ وفي القائمتين المخصصتين يمكن إظهاره
                ->toggleable(isToggledHiddenByDefault: static::receiptType() !== null),
            Tables\Columns\TextColumn::make('maintenance_record_id')
                ->label('أمر الصيانة')
                ->formatStateUsing(fn($state, Treasury $record) => static::maintenanceRecordLabel($record->maintenanceRecord))
                ->placeholder('-')
                ->wrap()
                ->toggleable(isToggledHiddenByDefault: true)
                ->url(fn(Treasury $record) => $record->maintenance_record_id ? MaintenanceRecordResource::getUrl('edit', ['record' => $record->maintenance_record_id]) : null)
                // البحث العام يشمل بيانات أمر الصيانة: رقمه، اللوحة، الماركة، اسم الزبون وهاتفه
                ->searchable(query: function (Builder $query, string $search): Builder {
                    $like = "%{$search}%";
                    return $query->orWhere(function (Builder $q) use ($search, $like) {
                        if (ctype_digit(ltrim($search, '#'))) {
                            $q->orWhere('maintenance_record_id', (int) ltrim($search, '#'));
                        }
                        $q->orWhereHas('maintenanceRecord.car', fn($c) => $c->where('license_plate', 'like', $like)
                            ->orWhere('make', 'like', $like))
                            ->orWhereHas('maintenanceRecord.car.customer', fn($c) => $c->where('name', 'like', $like)
                                ->orWhere('phone', 'like', $like));
                    });
                }),
            Tables\Columns\TextColumn::make('customer')
                ->label('الزبون')
                ->state(fn(Treasury $record) => $record->customerName())
                ->placeholder('-')
                ->toggleable(isToggledHiddenByDefault: true)
                ->url(fn(Treasury $record) => ($id = $record->maintenanceRecord?->car?->customer_id)
                    ? CustomerResource::getUrl('edit', ['record' => $id]) : null),
            Tables\Columns\TextColumn::make('supplier.name')->label('المورد')->placeholder('-')
                ->toggleable(isToggledHiddenByDefault: true)
                ->url(fn(Treasury $record) => $record->supplier_id ? SupplierResource::getUrl('edit', ['record' => $record->supplier_id]) : null)
                ->visible(fn() => static::receiptType() !== 'income'),
            Tables\Columns\TextColumn::make('purpose')->label('وذلك عن')->limit(40)->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('reference')->label(__('treasury.reference'))->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('note')->label(__('treasury.note'))->limit(40)->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('created_at')->label(__('treasury.created_at'))->date()
                ->toggleable(isToggledHiddenByDefault: true),

        ])->filters([
            Tables\Filters\Filter::make('date_range')
                ->form([
                    Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                    Forms\Components\DatePicker::make('to')->label('إلى تاريخ'),
                ])
                ->query(function (Builder $query, array $data) {
                    return $query
                        ->when($data['from'], fn($q) => $q->whereDate('transaction_date', '>=', $data['from']))
                        ->when($data['to'], fn($q) => $q->whereDate('transaction_date', '<=', $data['to']));
                }),

            Tables\Filters\SelectFilter::make('type')
                ->label('النوع')
                ->options([
                    'income' => 'إيراد',
                    'expense' => 'مصروف',
                ])
                ->visible(fn() => static::receiptType() === null),

            Tables\Filters\SelectFilter::make('status')
                ->label('الحالة')
                ->options(Treasury::statusLabels()),

            Tables\Filters\SelectFilter::make('receipt_type_id')
                ->label('نوع أمر القبض')
                ->relationship('receiptType', 'name')
                ->preload()
                ->visible(fn() => static::receiptType() !== 'expense'),

            Tables\Filters\SelectFilter::make('supplier_id')
                ->label('المورد')
                ->relationship('supplier', 'name')
                ->searchable()
                ->preload()
                ->visible(fn() => static::receiptType() !== 'income'),

            Tables\Filters\SelectFilter::make('mechanic_id')
                ->label('الفني')
                ->relationship('mechanic', 'name')
                ->searchable()
                ->preload()
                ->visible(fn() => static::receiptType() !== 'income'),

            Tables\Filters\SelectFilter::make('account_id')
                ->label('الحساب')
                ->relationship('account', 'name')
                ->searchable()
                ->preload(),

            Tables\Filters\Filter::make('customer')
                ->form([
                    Forms\Components\Select::make('customer_id')
                        ->label('الزبون')
                        ->searchable()
                        ->getSearchResultsUsing(fn(string $search) => \App\Models\Customer::query()
                            ->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")
                            ->limit(30)->pluck('name', 'id'))
                        ->getOptionLabelUsing(fn($value) => \App\Models\Customer::find($value)?->name),
                ])
                ->query(fn(Builder $query, array $data) => $query->when(
                    $data['customer_id'] ?? null,
                    fn($q, $id) => $q->where(fn($w) => $w->where('customer_id', $id)->orWhereHas('maintenanceRecord.car', fn($c) => $c->where('customer_id', $id)))
                ))
                ->indicateUsing(fn(array $data) => ($data['customer_id'] ?? null)
                    ? 'الزبون: ' . \App\Models\Customer::find($data['customer_id'])?->name : null),

            Tables\Filters\Filter::make('maintenance_record')
                ->form([
                    Forms\Components\TextInput::make('maintenance_record_id')->label('رقم أمر الصيانة')->numeric(),
                ])
                ->query(fn(Builder $query, array $data) => $query->when(
                    $data['maintenance_record_id'] ?? null,
                    fn($q, $id) => $q->where('maintenance_record_id', $id)
                ))
                ->indicateUsing(fn(array $data) => ($data['maintenance_record_id'] ?? null)
                    ? 'أمر الصيانة #' . $data['maintenance_record_id'] : null),

            Tables\Filters\Filter::make('amount_range')
                ->form([
                    Forms\Components\TextInput::make('min')->label('المبلغ من')->numeric(),
                    Forms\Components\TextInput::make('max')->label('المبلغ إلى')->numeric(),
                ])
                ->query(fn(Builder $query, array $data) => $query
                    ->when(filled($data['min'] ?? null), fn($q) => $q->where('amount', '>=', $data['min']))
                    ->when(filled($data['max'] ?? null), fn($q) => $q->where('amount', '<=', $data['max']))),
        ])
        ->filtersFormColumns(2)
            ->actions([
                // الطباعة والعرض من داخل صفحة الإيصال (اضغط على الصف)
                Tables\Actions\EditAction::make()->visible(fn() => static::receiptType() !== null),

                Tables\Actions\Action::make('confirm')
                    ->label('تأكيد')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('تأكيد الإيصال')
                    ->modalDescription('بعد التأكيد لا يمكن تعديل الإيصال أو حذفه، ويمكن طباعته.')
                    ->visible(fn(Treasury $record) => static::receiptType() !== null && Gate::allows('confirm', $record))
                    ->action(function (Treasury $record) {
                        $record->confirm();
                        Notification::make()->title('تم تأكيد الإيصال')->success()->send();
                    }),

                Tables\Actions\Action::make('cancel')
                    ->label('إلغاء')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->modalHeading('إلغاء الإيصال')
                    ->modalDescription('يبقى الإيصال في النظام بحالة "ملغي" ولا يدخل في التقارير. لا يمكن التراجع.')
                    ->form([
                        Forms\Components\TextInput::make('cancel_reason')
                            ->label('سبب الإلغاء')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->visible(fn(Treasury $record) => static::receiptType() !== null && Gate::allows('cancel', $record))
                    ->action(function (Treasury $record, array $data) {
                        $record->cancel($data['cancel_reason']);
                        Notification::make()->title('تم إلغاء الإيصال')->success()->send();
                    }),

            ])
            // الضغط على الصف يفتح الإيصال (عرض + طباعة)
            ->recordUrl(fn(Treasury $record) => static::getUrl('view', ['record' => $record]))
            // الأزرار في بداية الصف (يمين الجدول) بدل آخره، حتى لا تختفي خارج الشاشة
            ->actionsPosition(Tables\Enums\ActionsPosition::BeforeColumns)
            ->defaultSort('id', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTreasuries::route('/'),
            'create' => Pages\CreateTreasury::route('/create'),
            'view' => Pages\ViewTreasury::route('/{record}'),
            'edit' => Pages\EditTreasury::route('/{record}/edit'),
        ];
    }

    public static function getNavigationGroup(): string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('treasury.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('treasury.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('treasury.plural_label');
    }
}
