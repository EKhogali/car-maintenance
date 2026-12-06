<?php

namespace App\Filament\Resources\ServiceTypeResource\Pages;

use App\Filament\Resources\ServiceTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListServiceTypes extends ListRecords
{
    protected static string $resource = ServiceTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Actions\ExportTableAction::make(),
            ...\App\Filament\Actions\MasterDataSheetActions::make('services', 'update_service::type'),
            Actions\CreateAction::make(),
        ];
    }
}
