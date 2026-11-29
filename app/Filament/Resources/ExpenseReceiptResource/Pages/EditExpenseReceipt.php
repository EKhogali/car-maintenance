<?php

namespace App\Filament\Resources\ExpenseReceiptResource\Pages;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\EditTreasury;

class EditExpenseReceipt extends EditTreasury
{
    protected static string $resource = ExpenseReceiptResource::class;
}
