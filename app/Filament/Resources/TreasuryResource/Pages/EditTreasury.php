<?php

namespace App\Filament\Resources\TreasuryResource\Pages;

use App\Filament\Resources\TreasuryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTreasury extends EditRecord
{
    use Concerns\HasReceiptNavigation;

    protected static string $resource = TreasuryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->receiptNavigationActions(),
            Actions\DeleteAction::make(),
        ];
    }
}
