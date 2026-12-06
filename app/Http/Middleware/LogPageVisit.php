<?php

namespace App\Http\Middleware;

use App\Models\Car;
use App\Models\Customer;
use App\Models\MaintenanceRecord;
use App\Models\Treasury;
use App\Support\ActivityLogger;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** يسجل فتح كل شاشة (وطلب التقارير) في سجل النشاط. لا يتدخل في الاستجابة. */
class LogPageVisit
{
    /** صفحات التقارير: فتحها = طلب تقرير */
    private const REPORT_PAGES = ['financial-report', 'account-statement', 'payment-method-ledger', 'mechanic-statement', 'maintenance-reports', 'revenue-report'];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        try {
            $this->record($request, $response->getStatusCode());
        } catch (\Throwable $e) {
            report($e);
        }

        return $response;
    }

    private function record(Request $request, int $status): void
    {
        $route = $request->route();
        $name = $route?->getName() ?? '';

        if (! $request->isMethod('GET') || $status >= 400 || ! auth()->check()
            || ! str_starts_with($name, 'filament.admin.') || str_contains($name, '.auth.')) {
            return;
        }

        // لا يتكرر السطر نفسه خلال 5 ثوان (إعادة تحميل سريعة)
        $key = 'activity.last.' . md5($request->fullUrl());
        if (session($key) && now()->timestamp - session($key) < 5) {
            return;
        }
        session([$key => now()->timestamp]);

        [$title, $isReport, $ctx] = $this->describe($route, $name);

        ActivityLogger::log($isReport ? 'report' : 'visit', ($isReport ? 'طلب تقرير: ' : 'فتح شاشة: ') . $title, null, $ctx,
            $request->query() ? ['المعطيات' => $request->query()] : []);
    }

    /** @return array{0:string,1:bool,2:array} */
    private function describe($route, string $name): array
    {
        $parts = explode('.', substr($name, strlen('filament.admin.')));
        $ctx = [];

        // صفحات مستقلة (تقارير، إعدادات، لوحة التحكم...)
        if ($parts[0] === 'pages') {
            $slug = $parts[1] ?? '';
            $page = collect(Filament::getPages())->first(fn($p) => $p::getSlug() === $slug);
            $title = $page ? (string) ($page::getNavigationLabel() ?: $slug) : $slug;

            return [$title, in_array($slug, self::REPORT_PAGES, true), $ctx];
        }

        // موارد: filament.admin.resources.{slug}.{page}
        if ($parts[0] === 'resources') {
            $slug = $parts[1] ?? '';
            $page = $parts[2] ?? 'index';
            $resource = collect(Filament::getResources())->first(fn($r) => $r::getSlug() === $slug);
            $label = $resource ? (string) $resource::getPluralModelLabel() : $slug;
            $pageLabel = ['index' => 'قائمة', 'create' => 'إضافة', 'edit' => 'تعديل', 'view' => 'عرض'][$page] ?? $page;
            $record = $route->parameter('record');
            $recordId = is_object($record) ? $record->getKey() : $record;

            if ($recordId) {
                $ctx = $this->contextFor($slug, (int) $recordId);
            }
            $qs = request()->query('maintenance_record_id');
            if (! $recordId && $qs) {
                $ctx['maintenance_record_id'] = (int) $qs;
            }

            return [$pageLabel . ' ' . $label . ($recordId ? ' رقم ' . $recordId : ''), false, $ctx];
        }

        return [$name, false, $ctx];
    }

    private function contextFor(string $slug, int $id): array
    {
        return match ($slug) {
            'customers' => ['customer_id' => $id],
            'cars' => ['car_id' => $id, 'customer_id' => Car::find($id)?->customer_id],
            'maintenance-records' => ($o = MaintenanceRecord::with('car')->find($id)) ? ['maintenance_record_id' => $id, 'car_id' => $o->car_id, 'customer_id' => $o->car?->customer_id] : [],
            'income-receipts', 'expense-receipts', 'treasuries' => ($t = Treasury::with('maintenanceRecord.car')->find($id)) ? ActivityLogger::contextFor($t) : [],
            default => [],
        };
    }
}
