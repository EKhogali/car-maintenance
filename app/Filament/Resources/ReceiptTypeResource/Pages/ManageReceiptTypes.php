<?php

namespace App\Filament\Resources\ReceiptTypeResource\Pages;

use App\Filament\Resources\ReceiptTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageReceiptTypes extends ManageRecords
{
    protected static string $resource = ReceiptTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
