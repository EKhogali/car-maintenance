<?php
namespace App\Filament\Resources;

use App\Filament\Resources\MaintenanceRecordPartResource\Pages;
use App\Models\MaintenanceRecordPart;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Models\MaintenanceRecord;
use App\Models\Part;

class MaintenanceRecordPartResource extends Resource
{
    protected static ?string $model = MaintenanceRecordPart::class;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    public static function form(Form $form): Form
    {
        return $form->schema([

            Forms\Components\Select::make('maintenance_record_id')
                ->label('طلب الصيانة')
                ->relationship('maintenanceRecord', 'id')
                ->searchable()
                ->preload()
                ->required(),

            ...static::partUsageFields(),

        ])->columns(1);
    }

    /**
     * حقول سطر قطعة الغيار، مشتركة بين هذه الصفحة وتبويب القطع داخل أمر الصيانة.
     * السعر للزبون = سعر التكلفة + قيمة الزيادة، وإن لم توجد زيادة فهو يساوي التكلفة.
     */
    public static function partUsageFields(): array
    {
        $recalc = function (callable $get, callable $set) {
            $cost = (float) ($get('cost_price') ?: 0);
            $markup = (float) ($get('markup') ?: 0);
            $set('unit_price', round($cost + $markup, 3));
        };

        return [
            Forms\Components\Select::make('part_id')
                ->label('القطعة')
                ->relationship('part', 'name')
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function ($state, callable $get, callable $set) use ($recalc) {
                    if (blank($get('cost_price')) && filled($state)) {
                        $set('cost_price', Part::find($state)?->price);
                        $recalc($get, $set);
                    }
                })
                // إضافة قطعة جديدة على الطاير دون مغادرة الشاشة
                ->createOptionForm([
                    Forms\Components\TextInput::make('name')->label('اسم القطعة')->required(),
                    Forms\Components\TextInput::make('code')->label('رمز القطعة'),
                    Forms\Components\TextInput::make('price')->label('سعر التكلفة')->numeric()->required(),
                ])
                ->createOptionModalHeading('إضافة قطعة غيار جديدة')
                ->required(),

            // الترتيب المعتمد: قيمة القطعة (تكلفتها) ← الكمية ← المورد ← قيمة الشركة المضافة ← الإجماليان (للقراءة فقط)
            Forms\Components\TextInput::make('cost_price')
                ->label('قيمة قطعة الغيار (التكلفة للوحدة) - داخلي')
                ->helperText('تكلفة القطعة = قيمتها في فاتورة الشراء. لا تظهر للزبون')
                ->numeric()
                ->minValue(0)
                ->prefix('د.ل')
                ->required()
                ->live(onBlur: true)
                ->afterStateUpdated(fn(callable $get, callable $set) => $recalc($get, $set)),

            Forms\Components\TextInput::make('quantity')
                ->label('الكمية')
                ->numeric()
                ->default(1)
                ->minValue(1)
                ->live(onBlur: true)
                ->required(),

            // المورد من جدول الموردين، مع إضافة مورد جديد على الطاير من نفس الواجهة
            Forms\Components\Select::make('supplier_id')
                ->label('المورد')
                ->required()
                ->validationMessages(['required' => 'اختيار المورد إجباري عند تسجيل قطعة غيار'])
                ->relationship('supplier', 'name')
                ->searchable()
                ->preload()
                ->createOptionForm(\App\Filament\Resources\SupplierResource::fields())
                ->createOptionModalHeading('إضافة مورد جديد'),

            Forms\Components\TextInput::make('markup')
                ->label('القيمة التي تضيفها الشركة على القطعة (للوحدة)')
                ->numeric()
                ->minValue(0)
                ->default(0)
                ->prefix('د.ل')
                ->live(onBlur: true)
                ->afterStateUpdated(fn(callable $get, callable $set) => $recalc($get, $set)),

            Forms\Components\Hidden::make('unit_price')->dehydrated(),

            Forms\Components\Placeholder::make('cost_total_preview')
                ->label('إجمالي التكلفة (التكلفة × العدد)')
                ->content(fn(callable $get) => \App\Support\Fmt::money((float) ($get('quantity') ?: 0) * (float) ($get('cost_price') ?: 0)) . ' د.ل'),

            Forms\Components\Placeholder::make('line_total_preview')
                ->label('الإجمالي للزبون ((التكلفة + القيمة المضافة) × العدد)')
                ->content(fn(callable $get) => \App\Support\Fmt::money((float) ($get('quantity') ?: 0) * ((float) ($get('cost_price') ?: 0) + (float) ($get('markup') ?: 0))) . ' د.ل'),
        ];
    }

    // تقرير للقراءة فقط: لا إضافة ولا تعديل ولا إلغاء من هنا (تتم من تبويب القطع داخل أمر الصيانة)
    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }
    public static function canDelete($record): bool { return false; }
    public static function canDeleteAny(): bool { return false; }

    public static function table(Table $table): Table
    {
        $money = fn($state) => \App\Support\Fmt::money($state) . ' د.ل';

        return $table
            ->modifyQueryUsing(fn($query) => $query->with(['maintenanceRecord.car.customer', 'part', 'supplier', 'supplierReceipt']))
            ->columns([
                Tables\Columns\TextColumn::make('maintenance_record_id')
                    ->label('أمر الصيانة')
                    ->sortable()->searchable()
                    ->url(fn($record) => MaintenanceRecordResource::getUrl('edit', ['record' => $record->maintenance_record_id])),
                Tables\Columns\TextColumn::make('customer')
                    ->label('الزبون')
                    ->state(fn($record) => $record->maintenanceRecord?->car?->customer?->name)
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('part.name')->label('القطعة')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('supplier.name')->label('المورد')->placeholder('-')->sortable(),
                Tables\Columns\TextColumn::make('quantity')->label('الكمية'),
                Tables\Columns\TextColumn::make('cost_price')->label('سعر التكلفة')->formatStateUsing($money)->toggleable(),
                Tables\Columns\TextColumn::make('markup')->label('الزيادة')->formatStateUsing($money)->toggleable(),
                Tables\Columns\TextColumn::make('unit_price')->label('السعر للزبون')->formatStateUsing($money),
                Tables\Columns\TextColumn::make('line_total')->label('إجمالي الزبون')
                    ->state(fn($record) => $record->lineTotal())->formatStateUsing($money),
                Tables\Columns\IconColumn::make('paid')->label('مدفوع للمورد')->boolean()
                    ->state(fn($record) => $record->isPaidToSupplier()),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('supplier_id')->label('المورد')->relationship('supplier', 'name')->searchable()->preload(),
                Tables\Filters\SelectFilter::make('part_id')->label('القطعة')->relationship('part', 'name')->searchable()->preload(),
                Tables\Filters\TernaryFilter::make('paid')->label('مدفوع للمورد')
                    ->queries(
                        true: fn(Builder $q) => $q->whereNotNull('supplier_receipt_id'),
                        false: fn(Builder $q) => $q->whereNull('supplier_receipt_id'),
                        blank: fn(Builder $q) => $q,
                    ),
            ])
            ->actions([])
            ->bulkActions([])
            ->defaultSort('maintenance_record_id', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMaintenanceRecordParts::route('/'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return 'تقرير قطع غيار الأوامر';
    }

    public static function getNavigationGroup(): string
    {
        return __('Transactional Data');
    }

    public static function getModelLabel(): string
    {
        return 'استخدام قطعة';
    }

    public static function getPluralModelLabel(): string
    {
        return 'قطع مستخدمة';
    }
}
