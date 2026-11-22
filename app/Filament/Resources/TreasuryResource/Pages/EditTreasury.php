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
            ...$this->receiptWorkflowActions(),
            ...$this->receiptNavigationActions(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // من لا يملك صلاحية تعديل التاريخ لا يغيّر تاريخ الإيصال المحفوظ
        if (!TreasuryResource::canChangeDate()) {
            unset($data['transaction_date']);
        }

        return $data;
    }
}
