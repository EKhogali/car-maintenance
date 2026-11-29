<?php

namespace App\Filament\Resources\TreasuryResource\Pages;

use App\Filament\Resources\TreasuryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTreasury extends CreateRecord
{
    protected static string $resource = TreasuryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // من لا يملك صلاحية تعديل التاريخ يُسجَّل إيصاله بتاريخ اليوم مهما أُرسل من النموذج
        if (!TreasuryResource::canChangeDate()) {
            $data['transaction_date'] = now()->toDateString();
        }

        return $data;
    }
}
