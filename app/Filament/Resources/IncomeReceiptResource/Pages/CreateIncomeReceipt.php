<?php

namespace App\Filament\Resources\IncomeReceiptResource\Pages;

use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\CreateTreasury;

class CreateIncomeReceipt extends CreateTreasury
{
    protected static string $resource = IncomeReceiptResource::class;
}
