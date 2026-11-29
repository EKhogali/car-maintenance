<?php

namespace App\Filament\Resources\IncomeReceiptResource\Pages;

use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\EditTreasury;

class EditIncomeReceipt extends EditTreasury
{
    protected static string $resource = IncomeReceiptResource::class;
}
