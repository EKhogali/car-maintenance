<?php

namespace App\Filament\Resources\ExpenseReceiptResource\Pages;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\ViewTreasury;

class ViewExpenseReceipt extends ViewTreasury
{
    protected static string $resource = ExpenseReceiptResource::class;
}