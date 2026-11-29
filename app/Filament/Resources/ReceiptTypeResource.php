<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ReceiptTypeResource\Pages;
use App\Models\ReceiptType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * أنواع أمر القبض (جدول جانبي): تظهر كخيارات في حقل "نوع أمر القبض" عند إضافة إيصال قبض جديد.
 * لا يُحذف نوع (منع الحذف في كل النظام)، ويمكن إيقافه فلا يظهر في الإيصالات الجديدة.
 */
class ReceiptTypeResource extends Resource
{
    protected static ?string $model = ReceiptType::class;

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $slug = 'receipt-types';

    protected static ?int $navigationSort = 20;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->label('اسم النوع')->required()->maxLength(255),
            Forms\Components\TextInput::make('sort_order')->label('الترتيب')->numeric()->default(fn() => (int) ReceiptType::max('sort_order') + 1),
            Forms\Components\Hidden::make('receipt_kind')->default('income'),
            Forms\Components\Toggle::make('is_active')->label('مفعل')->default(true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('sort_order')->label('الترتيب')->sortable(),
                Tables\Columns\TextColumn::make('name')->label('اسم النوع')->searchable(),
                Tables\Columns\IconColumn::make('is_active')->label('مفعل')->boolean(),
                Tables\Columns\TextColumn::make('treasuries_count')->label('عدد الإيصالات')->counts('treasuries'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageReceiptTypes::route('/'),
        ];
    }

    public static function getNavigationGroup(): string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return 'أنواع أمر القبض';
    }

    public static function getModelLabel(): string
    {
        return 'نوع أمر قبض';
    }

    public static function getPluralModelLabel(): string
    {
        return 'أنواع أمر القبض';
    }
}
