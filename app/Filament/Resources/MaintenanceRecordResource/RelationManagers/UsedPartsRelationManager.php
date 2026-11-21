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

    public function isReadOnly(): bool
    {
        return false;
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
                Tables\Columns\TextColumn::make('quantity')->label('الكمية'),
                Tables\Columns\TextColumn::make('cost_price')
                    ->label('التكلفة (داخلي)')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 2) . ' د.ل'),
                Tables\Columns\TextColumn::make('markup')
                    ->label('الزيادة')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 2) . ' د.ل'),
                Tables\Columns\TextColumn::make('unit_price')
                    ->label('السعر للزبون')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 2) . ' د.ل'),
                Tables\Columns\TextColumn::make('line_total')
                    ->label('الإجمالي')
                    ->state(fn($record) => $record->quantity * $record->unit_price)
                    ->formatStateUsing(fn($state) => number_format((float) $state, 2) . ' د.ل'),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('إضافة قطعة'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->label('إلغاء القطعة')
                    ->modalHeading('إلغاء قطعة الغيار من أمر الصيانة')
                    ->modalDescription('ستُحذف القطعة من هذا الأمر ويُعاد حساب الإجمالي. هل أنت متأكد؟'),
            ])
            ->emptyStateHeading('لا توجد قطع غيار في هذا الأمر');
    }
}
