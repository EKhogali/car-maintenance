<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierResource\Pages;
use App\Models\Supplier;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** الموردون: بياناتهم، وقيمة ما اشتُري منهم بسعر التكلفة، وما صُرف لهم، والمتبقي لهم */
class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $recordTitleAttribute = 'name';

    /** حقول المورد، مشتركة مع "إضافة مورد" على الطاير من داخل قطع الغيار */
    public static function fields(): array
    {
        return [
            Forms\Components\TextInput::make('name')->label('اسم المورد')->required()->maxLength(255),
            Forms\Components\TextInput::make('phone')->label('الهاتف')->tel()->maxLength(50),
            Forms\Components\TextInput::make('address')->label('العنوان')->maxLength(255),
            Forms\Components\Textarea::make('note')->label('ملاحظات')->columnSpanFull(),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields())->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('اسم المورد')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('phone')->label('الهاتف')->searchable()->placeholder('-'),
                Tables\Columns\TextColumn::make('purchases')->label('المشتريات (بالتكلفة)')
                    ->state(fn(Supplier $record) => $record->purchasesTotal())
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل'),
                Tables\Columns\TextColumn::make('paid')->label('المصروف له')
                    ->state(fn(Supplier $record) => $record->paidTotal())
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')
                    // الضغط يفتح إيصالات الصرف الخاصة بهذا المورد
                    ->url(fn(Supplier $record) => ExpenseReceiptResource::getUrl('index', [
                        'tableFilters' => ['supplier_id' => ['value' => $record->id]],
                    ])),
                Tables\Columns\TextColumn::make('balance')->label('المتبقي له')
                    ->state(fn(Supplier $record) => $record->purchasesTotal() - $record->paidTotal())
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')
                    ->color(fn($state) => $state > 0 ? 'danger' : 'success')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('address')->label('العنوان')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }

    public static function getNavigationGroup(): string
    {
        return __('Master Data');
    }

    public static function getNavigationLabel(): string
    {
        return 'الموردون';
    }

    public static function getModelLabel(): string
    {
        return 'مورد';
    }

    public static function getPluralModelLabel(): string
    {
        return 'الموردون';
    }
}
