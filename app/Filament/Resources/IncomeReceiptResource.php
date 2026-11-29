<?php

namespace App\Filament\Resources;

use App\Filament\Resources\IncomeReceiptResource\Pages;

/**
 * شاشة وقائمة مستقلة لـإيصالات القبض. نفس جدول الخزينة ونفس الترقيم، مفلترة بالنوع.
 * الصلاحيات تتبع TreasuryPolicy (صلاحيات الخزينة الحالية).
 */
class IncomeReceiptResource extends TreasuryResource
{
    protected static ?string $slug = 'income-receipts';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?int $navigationSort = 1;

    public static function receiptType(): ?string
    {
        return 'income';
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIncomeReceipts::route('/'),
            'create' => Pages\CreateIncomeReceipt::route('/create'),
            'view' => Pages\ViewIncomeReceipt::route('/{record}'),
            'edit' => Pages\EditIncomeReceipt::route('/{record}/edit'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return 'إيصالات القبض';
    }

    public static function getModelLabel(): string
    {
        return 'إيصال قبض';
    }

    public static function getPluralModelLabel(): string
    {
        return 'إيصالات القبض';
    }
}
