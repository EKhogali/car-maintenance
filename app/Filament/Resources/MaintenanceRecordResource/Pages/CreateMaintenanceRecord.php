<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Pages;

use App\Filament\Resources\MaintenanceRecordResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMaintenanceRecord extends CreateRecord
{
    protected static string $resource = MaintenanceRecordResource::class;

    /** بعد الحفظ يفتح الأمر للتعديل حيث تبويب "قطع الغيار" (التكلفة والزيادة والإجمالي والمورد) */
    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'تم حفظ أمر الصيانة. أضف قطع الغيار من تبويب "قطع الغيار" أعلى الصفحة';
    }
}
