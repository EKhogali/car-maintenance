<?php

namespace App\Filament\Resources\ExpenseReceiptResource\Pages;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\CreateTreasury;

class CreateExpenseReceipt extends CreateTreasury
{
    protected static string $resource = ExpenseReceiptResource::class;
}
