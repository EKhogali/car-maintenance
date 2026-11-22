<?php

namespace App\Observers;

class MaintenanceRecordPartObserver
{
    public function saved($service)
{
    $service->maintenanceRecord->recalculateTotals();
}

public function deleted($service)
{
    // أثر الحذف: من حذف، ومن أي أمر، وبيانات السطر كاملة (في storage/logs/laravel.log)
    \Illuminate\Support\Facades\Log::info('حذف سطر قطعة غيار من أمر صيانة', [
        'user_id' => auth()->id(),
        'user' => auth()->user()?->name,
        'line' => $service->getAttributes(),
    ]);

    $service->maintenanceRecord->recalculateTotals();
}

}
