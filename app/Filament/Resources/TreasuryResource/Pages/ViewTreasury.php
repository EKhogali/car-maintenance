<?php

namespace App\Filament\Resources\TreasuryResource\Pages;

use App\Filament\Resources\TreasuryResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

/** عرض الإيصال (للمؤكد والملغي اللذين لا يُعدلان) مع أزرار الانتقال */
class ViewTreasury extends ViewRecord
{
    use Concerns\HasReceiptNavigation;

    protected static string $resource = TreasuryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->receiptNavigationActions(),
            Actions\EditAction::make(),
        ];
    }
}
