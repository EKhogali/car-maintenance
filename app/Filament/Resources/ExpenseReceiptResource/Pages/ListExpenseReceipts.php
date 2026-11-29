<?php

namespace App\Filament\Resources\ExpenseReceiptResource\Pages;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\ListTreasuries;

class ListExpenseReceipts extends ListTreasuries
{
    protected static string $resource = ExpenseReceiptResource::class;
}
