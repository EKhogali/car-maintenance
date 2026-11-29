<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// يثبت استحقاقات الفنيين للأوامر القديمة التي غطى المحصَّل فيها نصيب الفني (آمن للتكرار: لا يكرر ولا يحذف)
Artisan::command('mechanics:sync-accruals', function () {
    $count = 0;
    \App\Models\MaintenanceRecord::query()->whereNotNull('mechanic_id')->where('mechanic_amount', '>', 0)
        ->chunkById(200, function ($orders) use (&$count) {
            foreach ($orders as $order) {
                if (\App\Models\MechanicAccrual::syncFor($order)) {
                    $count++;
                }
            }
        });
    $this->info("أوامر لها استحقاق فني مثبت: {$count}");
})->purpose('Record mechanic accruals for existing maintenance orders');
