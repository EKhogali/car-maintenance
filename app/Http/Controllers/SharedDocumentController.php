<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRecord;
use App\Models\SharedDocument;
use App\Models\Treasury;
use App\Support\ActivityLogger;

/** يفتح مستندا مشاركا برابطه المؤقت (بدون تسجيل دخول): فاتورة زبون أو إيصال، مع طباعة وتحميل PDF. */
class SharedDocumentController extends Controller
{
    public function show(string $token)
    {
        $doc = SharedDocument::where('token', $token)->first();
        abort_unless($doc && $doc->isValid(), 404);

        if ($doc->type === 'invoice') {
            $order = MaintenanceRecord::with(['car.customer', 'services.serviceType', 'partUsages.part'])->findOrFail($doc->subject_id);
            $title = 'فاتورة صيانة رقم ' . $order->id;
            $html = view('customer-invoice', ['record' => $order])->render();
        } else {
            $receipt = Treasury::with(['account', 'receiptType', 'supplier', 'mechanic', 'customer', 'maintenanceRecord.car.customer'])->findOrFail($doc->subject_id);
            abort_unless($receipt->canPrint(), 404);
            $title = ($receipt->type === 'income' ? 'أمر قبض' : 'إذن صرف') . ' ' . $receipt->display_no;
            $html = view('treasury-receipt', ['receipt' => $receipt, 'copies' => 1])->render();
        }

        $doc->increment('views');
        ActivityLogger::log('visit', 'فتح مستند مشارك: ' . $title . ' (' . ($doc->channel ?? 'رابط') . ')');

        return response()->view('shared-document', ['title' => $title, 'html' => $html])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
