<?php

namespace App\Filament\Resources\MaintenanceRecordResource\RelationManagers;

use App\Filament\Resources\MaintenanceRecordPartResource;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * قطع الغيار داخل أمر الصيانة: إضافة (مع إنشاء قطعة جديدة على الطاير) وتعديل وإلغاء.
 * الإجماليات تُعاد حسابها تلقائيا عبر MaintenanceRecordPartObserver.
 */
class UsedPartsRelationManager extends RelationManager
{
    protected static string $relationship = 'partUsages';

    protected static ?string $title = 'قطع الغيار';

    protected static ?string $modelLabel = 'قطعة غيار';

    protected static ?string $pluralModelLabel = 'قطع الغيار';

    // الأمر المقفل: الجدول للعرض فقط
    public function isReadOnly(): bool
    {
        return (bool) $this->getOwnerRecord()->isClosed();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema(MaintenanceRecordPartResource::partUsageFields())
            ->columns(1);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                Tables\Columns\TextColumn::make('part.name')->label('القطعة'),
                Tables\Columns\TextColumn::make('supplier.name')->label('المورد')->placeholder('-')
                    ->url(fn($record) => $record->supplier_id ? \App\Filament\Resources\SupplierResource::getUrl('edit', ['record' => $record->supplier_id]) : null),
                Tables\Columns\TextColumn::make('cost_price')
                    ->label('التكلفة للوحدة (داخلي)')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 3) . ' د.ل'),
                Tables\Columns\TextColumn::make('quantity')->label('الكمية'),
                Tables\Columns\TextColumn::make('markup')
                    ->label('القيمة المضافة للوحدة')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 3) . ' د.ل'),
                Tables\Columns\TextColumn::make('cost_total')
                    ->label('إجمالي التكلفة')
                    ->state(fn($record) => $record->costTotal())
                    ->formatStateUsing(fn($state) => number_format((float) $state, 3) . ' د.ل'),
                Tables\Columns\TextColumn::make('line_total')
                    ->label('الإجمالي للزبون')
                    ->state(fn($record) => $record->lineTotal())
                    ->formatStateUsing(fn($state) => number_format((float) $state, 3) . ' د.ل'),
                // للقراءة فقط: تُعلَّم تلقائيا عند "دفعة لمورد"، وتُلغى العلامة إن أُلغي إذن الصرف
                Tables\Columns\CheckboxColumn::make('paid_to_supplier')
                    ->label('مدفوع للمورد')
                    ->state(fn($record) => $record->isPaidToSupplier())
                    ->disabled()
                    ->tooltip(fn($record) => $record->isPaidToSupplier() ? 'إذن الصرف رقم ' . ($record->supplierReceipt?->display_no ?? $record->supplier_receipt_id) : 'لم يُدفع ثمنها للمورد بعد'),
            ])
            ->modifyQueryUsing(fn($query) => $query->with(['part', 'supplier', 'supplierReceipt']))
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('إضافة قطعة')
                    ->after(fn($livewire) => $livewire->dispatch('refreshOrderStats')),
            ])
            ->actions([
                // القطعة المدفوعة للمورد لا تُعدَّل ولا تُلغى (حتى لا يختلف مبلغ إذن الصرف عن قطعه)
                Tables\Actions\EditAction::make()
                    ->hidden(fn($record) => $record->isPaidToSupplier())
                    ->after(fn($livewire) => $livewire->dispatch('refreshOrderStats')),
                // استثناء من منع الحذف: إزالة سطر قطعة خاطئ (بصلاحية حذف قطع الأوامر)، ويُسجَّل في سجل النظام
                Tables\Actions\DeleteAction::make()
                    ->label('إلغاء القطعة')
                    ->hidden(fn($record) => $record->isPaidToSupplier())
                    ->modalHeading('إلغاء قطعة الغيار من أمر الصيانة')
                    ->modalDescription('ستُزال القطعة من هذا الأمر ويُعاد حساب الإجمالي، ويُسجَّل ذلك باسمك. هل أنت متأكد؟')
                    ->after(fn($livewire) => $livewire->dispatch('refreshOrderStats')),
            ])
            ->emptyStateHeading('لا توجد قطع غيار في هذا الأمر');
    }
}
