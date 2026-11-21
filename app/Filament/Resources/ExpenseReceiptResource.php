<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseReceiptResource\Pages;

/**
 * شاشة وقائمة مستقلة لـإيصالات الصرف. نفس جدول الخزينة ونفس الترقيم، مفلترة بالنوع.
 * الصلاحيات تتبع TreasuryPolicy (صلاحيات الخزينة الحالية).
 */
class ExpenseReceiptResource extends TreasuryResource
{
    protected static ?string $slug = 'expense-receipts';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?int $navigationSort = 2;

    public static function receiptType(): ?string
    {
        return 'expense';
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenseReceipts::route('/'),
            'create' => Pages\CreateExpenseReceipt::route('/create'),
            'view' => Pages\ViewExpenseReceipt::route('/{record}'),
            'edit' => Pages\EditExpenseReceipt::route('/{record}/edit'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return 'إيصالات الصرف';
    }

    public static function getModelLabel(): string
    {
        return 'إيصال صرف';
    }

    public static function getPluralModelLabel(): string
    {
        return 'إيصالات الصرف';
    }
}
