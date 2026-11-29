<?php

namespace App\Filament\Resources\IncomeReceiptResource\Pages;

use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\TreasuryResource\Pages\ViewTreasury;

class ViewIncomeReceipt extends ViewTreasury
{
    protected static string $resource = IncomeReceiptResource::class;
}