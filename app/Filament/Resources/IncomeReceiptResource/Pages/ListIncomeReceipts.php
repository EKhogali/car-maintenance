<?php

namespace App\Filament\Resources\IncomeReceiptResource\Pages;

use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\ListTreasuries;

class ListIncomeReceipts extends ListTreasuries
{
    protected static string $resource = IncomeReceiptResource::class;
}
