<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseInvoiceResource\Pages;
use App\Filament\Resources\PurchaseInvoiceResource\RelationManagers;
use App\Models\PurchaseInvoice;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * فواتير المشتريات من الموردين: رأس الفاتورة وبنودها (قطع بسعر التكلفة). البند قد لا يكون مربوطا بأمر صيانة
 * فيبقى متاحا لإدراجه في أي أمر مفتوح لاحقا. الدفع للمورد من الفاتورة هنا، أو من داخل أمر الصيانة.
 */
class PurchaseInvoiceResource extends Resource
{
    protected static ?string $model = PurchaseInvoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $recordTitleAttribute = 'id';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('supplier_id')
                ->label('المورد')
                ->relationship('supplier', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->createOptionForm(SupplierResource::fields())
                ->createOptionModalHeading('إضافة مورد جديد'),
            Forms\Components\DatePicker::make('invoice_date')
                ->label('تاريخ الفاتورة')
                ->default(now())
                ->required(),
            Forms\Components\TextInput::make('reference')
                ->label('رقم فاتورة المورد (الورقية)')
                ->maxLength(100),
            Forms\Components\Textarea::make('note')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn($query) => $query->with('supplier')->withCount('lines'))
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('رقم الفاتورة')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('supplier.name')->label('المورد')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('invoice_date')->label('التاريخ')->date(Fmt::DATE)->sortable(),
                Tables\Columns\TextColumn::make('reference')->label('رقم فاتورة المورد')->placeholder('-')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('lines_count')->label('البنود'),
                Tables\Columns\TextColumn::make('total')->label('الإجمالي')
                    ->state(fn(PurchaseInvoice $r) => $r->total())
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل'),
                Tables\Columns\TextColumn::make('paid')->label('المدفوع')
                    ->state(fn(PurchaseInvoice $r) => $r->paidTotal())
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل'),
                Tables\Columns\TextColumn::make('remaining')->label('المتبقي للمورد')
                    ->state(fn(PurchaseInvoice $r) => $r->remaining())
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')
                    ->color(fn($state) => $state > 0 ? 'danger' : 'success')
                    ->weight('bold'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('supplier_id')->label('المورد')->relationship('supplier', 'name')->searchable()->preload(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('فتح'),
            ])
            ->recordUrl(fn(PurchaseInvoice $r) => static::getUrl('edit', ['record' => $r]))
            ->defaultSort('id', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\LinesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseInvoices::route('/'),
            'create' => Pages\CreatePurchaseInvoice::route('/create'),
            'edit' => Pages\EditPurchaseInvoice::route('/{record}/edit'),
        ];
    }

    public static function getNavigationGroup(): string
    {
        return __('Transactional Data');
    }

    public static function getNavigationLabel(): string
    {
        return 'فواتير المشتريات';
    }

    public static function getModelLabel(): string
    {
        return 'فاتورة مشتريات';
    }

    public static function getPluralModelLabel(): string
    {
        return 'فواتير المشتريات';
    }
}
