<?php

namespace App\Filament\Resources\PaymentMethodAccountResource\Pages;

use App\Filament\Resources\PaymentMethodAccountResource;
use Filament\Resources\Pages\EditRecord;

class EditPaymentMethodAccount extends EditRecord
{
    protected static string $resource = PaymentMethodAccountResource::class;

    protected function getRedirectUrl(): ?string
    {
        return static::getResource()::getUrl('index');
    }
}
