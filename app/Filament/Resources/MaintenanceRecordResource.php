<?php

namespace App\Filament\Resources;


use App\Filament\Resources\MaintenanceRecordResource\Pages;
use App\Filament\Resources\MaintenanceRecordResource\RelationManagers;
use App\Models\MaintenanceRecord;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
// use Torgodly\Html2Media\Actions\Html2MediaAction;
// أزرار الطباعة ترسم المحتوى عند فتح المعاينة فقط (إصلاح البطء)
use App\Filament\Actions\PrintAction as Html2MediaExportAction;
use App\Filament\Actions\PrintAction as Html2MediaAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\ComponentContainer;



class MaintenanceRecordResource extends Resource
{
    protected static ?string $model = MaintenanceRecord::class;

    // البحث العام في أعلى الشاشة: برقم الأمر أو اللوحة أو اسم الزبون أو هاتفه
    public static function getGloballySearchableAttributes(): array
    {
        return ['id', 'car.license_plate', 'car.customer.name', 'car.customer.phone'];
    }

    public static function getGlobalSearchResultTitle(\Illuminate\Database\Eloquent\Model $record): string
    {
        return 'أمر صيانة رقم ' . $record->id;
    }

    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return array_filter([
            'الزبون' => $record->car?->customer?->name,
            'السيارة' => trim(($record->car?->make ?? '') . ' ' . ($record->car?->license_plate ?? '')),
            'التاريخ' => \App\Support\Fmt::date($record->service_date),
        ]);
    }

    public static function getGlobalSearchEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('car.customer');
    }

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {

        return $form->disabled(fn($record) => $record?->isClosed())->schema([
            Forms\Components\Section::make(__('car.plural_label'))
                ->schema([
                    Forms\Components\Select::make('car_id')
                        ->label(__('maintenance.car'))
                        ->relationship('car', 'license_plate')
                        ->searchable()
                        ->preload()
                        ->createOptionForm([
                            Forms\Components\Select::make('customer_id')
                                ->label(__('car.customer'))
                                ->relationship('customer', 'name')
                                ->searchable()
                                ->required()
                                ->preload()
                                ->createOptionForm([
                                    Forms\Components\TextInput::make('name')
                                        ->label(__('customer.name'))
                                        ->required()
                                        ->maxLength(100),

                                    Forms\Components\TextInput::make('phone')
                                        ->label(__('customer.phone'))
                                        ->required()
                                        ->maxLength(20),

                                    Forms\Components\TextInput::make('email')
                                        ->label(__('customer.email'))
                                        ->email()
                                        ->maxLength(100),

                                    Forms\Components\TextInput::make('city')
                                        ->label(__('customer.city'))
                                        ->required(),

                                    Forms\Components\TextInput::make('address')
                                        ->label(__('customer.address')),

                                    Forms\Components\TextInput::make('national_id')
                                        ->label(__('customer.national_id')),

                                    Forms\Components\Textarea::make('notes')
                                        ->label(__('customer.notes'))
                                        ->rows(3),
                                ]),

                            \App\Filament\Resources\CarMakeResource::select(),

                            Forms\Components\TextInput::make('model')
                                ->label(__('car.model'))
                                ->required(),

                            Forms\Components\TextInput::make('year')
                                ->label(__('car.year'))
                                ->numeric()
                                ->required(),

                            Forms\Components\TextInput::make('vin')
                                ->label(__('car.vin'))
                                ->required(),

                            Forms\Components\TextInput::make('license_plate')
                                ->label(__('car.license_plate'))
                                ->required(),

                            Forms\Components\TextInput::make('color')
                                ->label(__('car.color')),

                            Forms\Components\TextInput::make('mileage')
                                ->label(__('car.mileage'))
                                ->numeric()
                                ->hidden()
                                ->default(0),

                            Forms\Components\TextInput::make('engine_type')
                                ->label(__('car.engine_type')),

                            Forms\Components\TextInput::make('transmission')
                                ->label(__('car.transmission')),

                            Forms\Components\Textarea::make('notes')
                                ->label(__('car.notes'))
                                ->rows(3),
                        ])
                        ->required()
                        ->preload(),
                ])
                ->columns(1),
            // ----------------------


            Forms\Components\Select::make('mechanic_id')
                ->relationship('mechanic', 'name')
                ->searchable()
                ->preload()
                ->label(__('maintenance.mechanic'))
                ->reactive()                                        // ← required for afterStateUpdated
                ->afterStateUpdated(function ($state, $set, $get) {
                    $defaultPct = \App\Models\Mechanic::find($state)?->work_pct ?? 0;

                    // If the current value is still the previous default (i.e. not edited manually),
                    // update it; otherwise leave the manually-overridden value alone.
                    $wasManual = ($get('mechanic_pct') ?? null) !== ($get('mechanic_default_pct') ?? null);

                    if (!$wasManual) {
                        $set('mechanic_pct', $defaultPct);
                    }

                    // remember the new default for next time
                    $set('mechanic_default_pct', $defaultPct);
                }),


            Forms\Components\TextInput::make('mechanic_pct')
                ->label('نسبة الفني (%)')
                ->numeric()
                ->suffix('%')
                ->helperText('تُنسخ من بيانات الفني عند اختياره، ويمكن تعديلها لهذا الأمر فقط دون أن تتأثر الأوامر الأخرى')
                // نسبة مئوية (45 = 45%)، قابلة للتعديل لمن يملك صلاحية edit_pct_mechanic
                ->disabled(fn() => ! auth()->user()?->can('edit_pct_mechanic'))
                ->minValue(0)
                ->maxValue(100)
                ->dehydrated(true),   // still gets saved with the record

            // (optional) tiny helper field – stays in Livewire only, never saved:
            Forms\Components\Hidden::make('mechanic_default_pct')->dehydrated(false),

            Forms\Components\DatePicker::make('service_date')
                ->required()
                ->default(now())
                ->label(__('maintenance.service_date')),

            // حالة الأمر (للإحصائيات في صفحة الزبون): الأوامر الجديدة "قيد التنفيذ" حتى يُعلَّم الأمر مكتملا
            Forms\Components\Select::make('status')
                ->label('حالة الأمر')
                ->options(\App\Models\MaintenanceRecord::statusLabels())
                ->default(\App\Models\MaintenanceRecord::STATUS_IN_PROGRESS)
                ->selectablePlaceholder(false)
                ->required(),

            Forms\Components\TextInput::make('odometer_reading')
                ->numeric()
                ->label(__('maintenance.odometer'))
                ->required()
                ->numeric(),

            Forms\Components\Textarea::make('first_check')
                ->label('الفحص الأولي')
                ->rows(4),

            Forms\Components\Textarea::make('detailed_check')
                ->label('الفحص التفصيلي')
                ->rows(4),



            // الخدمات وقطع الغيار في تبويبين بجدولين (الإضافة من نافذة منبثقة)؛ هنا الخصم والخصم المكتسب فقط.
            // الإجماليات تُحسب في الخادم عند الحفظ وتظهر في بطاقات أعلى الصفحة، فلا حساب بطيء عند التنقل بين الحقول.
            // الخصم المسموح والخصم المكتسب لا يظهران إلا بعد حفظ رأس الأمر أول مرة (بعد التخزين الأولي)
            Forms\Components\Section::make('الخصم المسموح')
                ->visible(fn(string $operation) => $operation !== 'create')
                ->schema([
                    Forms\Components\TextInput::make('discount')
                        ->label('الخصم المسموح (على الخدمات)')
                        ->helperText('يُخصم من إجمالي الخدمات فقط (لا من قطع الغيار)، ولا يزيد عن إجمالي الخدمات، ولا يؤثر على أتعاب الفني (تُحسب نسبته من إجمالي الخدمات قبل الخصم). يُحسب الإجمالي النهائي عند الحفظ.')
                        ->numeric()
                        ->minValue(0)
                        ->default(0)
                        ->prefix('د.ل')
                        ->rule(fn(?MaintenanceRecord $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                            $services = (float) ($record?->services()->sum('price') ?? 0);
                            if ($record && (float) $value > $services + 0.0005) {
                                $fail('الخصم (' . number_format((float) $value, 3) . ') أكبر من إجمالي الخدمات (' . number_format($services, 3) . ').');
                            }
                        }),
                ]),

            // الخصم المكتسب: خصم يقدمه المورد على فاتورة القطع. لا يغيّر قيمة القطع ولا ما يدفعه الزبون،
            // ويُحمَّل على حساب الخصم المكتسب (من الإعدادات العامة) ويظهر ضمن الإيرادات في التقارير.
            Forms\Components\Section::make('الخصم المكتسب')
                ->visible(fn(string $operation) => $operation !== 'create')
                ->description('مثال: فاتورة القطع من المورد 1500 وقدّم المورد خصما 100: تبقى القطع بقيمتها 1500 كما هي، ويُثبَّت الخصم 100 كإيراد مكتسب.')
                ->schema([
                    Forms\Components\Select::make('earned_discount_supplier_id')
                        ->label('المورد')
                        ->options(fn() => \App\Models\Supplier::orderBy('name')->pluck('name', 'id'))
                        ->searchable(),
                    Forms\Components\TextInput::make('earned_discount')
                        ->label('قيمة الخصم المكتسب')
                        ->numeric()
                        ->minValue(0)
                        ->default(0)
                        ->prefix('د.ل'),
                ])
                ->columns(2),

            Forms\Components\DatePicker::make('next_due_date')
                ->label(__('maintenance.next_due_date'))
                ->default(now()->addMonth()),

        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            // بيانات السيارة والأمر: عمود واسع يتسع للنص كاملا (رقم الأمر، الشركة، الطراز، اللوحة)
            Tables\Columns\TextColumn::make('summary')
                ->label('بيانات السيارة')
                ->getStateUsing(function ($record) {
                    return sprintf(
                        '#%s — %s %s — لوحة %s',
                        $record->id,
                        $record->car?->make ?? '-',
                        $record->car?->model ?? '',
                        $record->car?->license_plate ?? '-',
                    );
                })
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $like = "%{$search}%";

                        $q->where('maintenance_records.id', 'like', $like)
                            ->orWhereHas(
                                'car',
                                fn($cq) =>
                                $cq->where('make', 'like', $like)
                                    ->orWhere('model', 'like', $like)
                                    ->orWhere('license_plate', 'like', $like)
                                    ->orWhere('vin', 'like', $like)
                            )
                            ->orWhereHas(
                                'car.customer',
                                fn($cq) =>
                                $cq->where('name', 'like', $like)
                                    ->orWhere('phone', 'like', $like)
                            )
                            ->orWhereHas('mechanic', fn($mq) => $mq->where('name', 'like', $like));
                    });
                })
                ->wrap()
                ->extraAttributes(['style' => 'min-width: 22rem; white-space: normal;']),

            Tables\Columns\TextColumn::make('mechanic.name')
                ->label(__('maintenance.mechanic'))
                ->url(fn(MaintenanceRecord $record) => $record->mechanic_id ? MechanicResource::getUrl('edit', ['record' => $record->mechanic_id]) : null),

            // الضغط على اسم الزبون يفتح بياناته
            Tables\Columns\TextColumn::make('car.customer.name')
                ->label('الزبون')
                ->url(fn(MaintenanceRecord $record) => $record->car?->customer_id ? CustomerResource::getUrl('edit', ['record' => $record->car->customer_id]) : null),

            Tables\Columns\TextColumn::make('service_date')
                ->label('تاريخ الصيانة')
                ->formatStateUsing(fn($state) => \App\Support\Fmt::date($state)),
        ])

            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('حالة الأمر')
                    ->options(\App\Models\MaintenanceRecord::statusLabels()),
                Tables\Filters\Filter::make('due')
                    ->label(__('maintenance.filter.due'))
                    ->query(fn($query) => $query->whereDate('next_due_date', '<=', now())),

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
                        fn($q, $id) => $q->whereHas('car', fn($c) => $c->where('customer_id', $id))
                    ))
                    ->indicateUsing(fn(array $data) => ($data['customer_id'] ?? null)
                        ? 'الزبون: ' . \App\Models\Customer::find($data['customer_id'])?->name : null),

                Tables\Filters\SelectFilter::make('mechanic_id')
                    ->label('الفني')
                    ->relationship('mechanic', 'name')
                    ->searchable()
                    ->preload(),

                Tables\Filters\Filter::make('service_date')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('تاريخ الخدمة من'),
                        Forms\Components\DatePicker::make('to')->label('تاريخ الخدمة إلى'),
                    ])
                    ->query(fn(Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn($q, $d) => $q->whereDate('service_date', '>=', $d))
                        ->when($data['to'] ?? null, fn($q, $d) => $q->whereDate('service_date', '<=', $d))),

                Tables\Filters\TernaryFilter::make('has_parts')
                    ->label('بها قطع غيار')
                    ->queries(
                        true: fn(Builder $q) => $q->whereHas('partUsages'),
                        false: fn(Builder $q) => $q->whereDoesntHave('partUsages'),
                    ),
            ])
            ->filtersFormColumns(2)
            ->actions([
                // كل الأزرار من "تعديل" فصاعدا مخفية في قائمة منسدلة تظهر بالضغط على زر "الإجراءات"
                Tables\Actions\ActionGroup::make([
                Tables\Actions\EditAction::make(),

                Tables\Actions\Action::make('edit_pct_mechanic')
                    ->label('نسبة الفني')
                    ->icon('heroicon-o-pencil')
                    ->form([
                        Forms\Components\TextInput::make('mechanic_pct')
                            ->label('نسبة الفني ')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->required()
                            ->default(fn($record) => $record->mechanic_pct),
                    ])
                    ->action(function (MaintenanceRecord $record, array $data) {
                        $record->mechanic_pct = $data['mechanic_pct'];
                        $record->save();
                    })
                    ->modalHeading('نسبة الفني')
                    ->requiresConfirmation()
                    ->visible(fn() => (bool) auth()->user()?->can('edit_pct_mechanic')),

                // إضافة أمر قبض مرتبط بهذا الأمر مباشرة
                Tables\Actions\Action::make('add_payment')
                    ->label('استلام دفعة')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn($record) => auth()->user()?->can('create_treasury') && ! $record->isClosed())
                    ->url(fn($record) => \App\Filament\Resources\IncomeReceiptResource::getUrl('create', [
                        'maintenance_record_id' => $record->id,
                    ])),

                // إذن صرف مرتبط بالأمر (للفني أو المورد أو غيرهما، يُحدَّد في النموذج)
                Tables\Actions\Action::make('add_expense')
                    ->label('إضافة إذن صرف')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('warning')
                    ->visible(fn($record) => auth()->user()?->can('create_treasury') && ! $record->isClosed())
                    ->url(fn($record) => \App\Filament\Resources\ExpenseReceiptResource::getUrl('create', array_filter([
                        'maintenance_record_id' => $record->id,
                        'mechanic_id' => $record->mechanic_id,
                    ]))),

                Html2MediaAction::make('print_receive_form')
                    ->label('نموذج استلام سيارة')
                    ->icon('heroicon-o-printer')
                    ->preview()
                    ->content(fn($record) => view('car-receive-form', ['car' => $record->car, 'record' => $record])),
                // بقية المطبوعات (فاتورة الزبون، فاتورة الفني، التقرير المالي) في "تقارير أوامر الصيانة" من لوحة التحكم
                ])->label('الإجراءات')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
            ])
            ->defaultSort('id', 'desc');
    }

    /**
     * تحميل العلاقات مسبقا: أزرار الطباعة ترسم محتوى المطبوعات لكل صف في الجدول،
     * فبدون هذا تتضاعف الاستعلامات مع كل صف وتبطؤ الصفحة.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'car.customer',
            'mechanic',
            'services.serviceType',
            'partUsages.part',
        ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ServicesRelationManager::class,
            RelationManagers\UsedPartsRelationManager::class,
        ];
    }


    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMaintenanceRecords::route('/'),
            'create' => Pages\CreateMaintenanceRecord::route('/create'),
            'edit' => Pages\EditMaintenanceRecord::route('/{record}/edit'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return __('maintenance.navigation_label');
    }

    public static function getNavigationGroup(): string
    {
        return __('Transactional Data');
    }

    public static function getModelLabel(): string
    {
        return __('maintenance.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('maintenance.plural_label');
    }

    public static function beforeSave(Form $form, Model $record): void
    {
        // Calculate total service type cost
        // $servicesCost = $record->serviceTypes()->sum('price');

        // // Calculate total part usage cost
        // $partsCost = $record->partUsages->sum(function ($part) {
        //     return $part->quantity * $part->unit_price;
        // });

        // // Combine
        // $record->cost = $servicesCost + $partsCost;

        // // Apply discount if set
        // $record->due = max(0, $record->cost - ($record->discount ?? 0));

        $record->recalculateTotals();

    }


    public static function beforeCreate(Form $form, Model $record): void
    {
        if ($record->mechanic_id) {
            $record->mechanic_pct = \App\Models\Mechanic::find($record->mechanic_id)?->work_pct ?? 0;
        }
    }


    // MaintenanceRecord.php


    public static function getNavigationBadge(): ?string
    {
        return (string) MaintenanceRecord::dueSoon()->count();
    }

}
