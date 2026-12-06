<?php

use App\Http\Controllers\SharedDocumentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// مستند مشارك برابط مؤقت (فاتورة زبون / إيصال) للإرسال بواتساب أو بريد؛ الرابط عشوائي ويحدّ بعدد مرات الطلب
Route::get('/d/{token}', [SharedDocumentController::class, 'show'])->middleware('throttle:60,1')->name('shared-document');

// ملاحظة: حُذف مسار /test-invoice/{id} العام (كان يعرض فاتورة أي أمر بلا تسجيل دخول)
