<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Widgets;

use App\Filament\Resources\CarResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\SupplierResource;
use App\Models\Customer;
use App\Models\MaintenanceRecord;
use App\Support\Fmt;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;

/**
 * بطاقات تعريف تحت بطاقات الأرقام: الزبون (فرد/شركة)، السيارة، والموردون الذين اشتُريت منهم قطع هذا الأمر.
 * الاسم كبير وتحته 3-4 معلومات أساسية.
 */
class OrderEntityCards extends Widget
{
    protected static string $view = 'filament.widgets.order-entity-cards';

    public ?Model $record = null;

    protected int | string | array $columnSpan = 'full';

    protected $listeners = ['refreshOrderStats' => '$refresh'];

    /** @return array<int, array{kind:string, name:string, badge:?string, rows:array<int,array{0:string,1:string}>, url:?string}> */
    public function getEntities(): array
    {
        /** @var MaintenanceRecord|null $order */
        $order = $this->record?->fresh(['car.customer']);
        if (! $order) {
            return [];
        }

        $user = auth()->user();
        $cards = [];
        $money = fn($v) => Fmt::money($v) . ' د.ل';

        if ($c = $order->car?->customer) {
            $rows = [];
            if ($c->isCompany()) {
                $rows[] = ['المندوب', trim(($c->representative_name ?: '-') . ($c->representative_phone ? ' — ' . $c->representative_phone : ''))];
                $rows[] = ['النشاط / النوع القانوني', trim(($c->company_activity ?: '-') . ($c->legal_form ? ' / ' . $c->legal_form : ''))];
            }
            $rows[] = ['الهاتف', $c->phone ?: '-'];
            $rows[] = ['العنوان', trim(($c->city ?: '') . ($c->address ? ' — ' . $c->address : '')) ?: '-'];
            $rows[] = ['المتبقي عليه (كل أوامره)', $money($c->remainingTotal())];
            $cards[] = [
                'kind' => 'الزبون', 'name' => $c->name, 'badge' => Customer::typeLabels()[$c->customer_type] ?? null,
                'rows' => $rows,
                'url' => $user?->can('view_any_customer') ? CustomerResource::getUrl('edit', ['record' => $c]) : null,
            ];
        }

        if ($car = $order->car) {
            $cards[] = [
                'kind' => 'السيارة', 'name' => trim($car->make . ' ' . $car->model . ($car->year ? ' ' . $car->year : '')), 'badge' => null,
                'rows' => array_values(array_filter([
                    ['رقم اللوحة', $car->license_plate ?: '-'],
                    ['رقم الهيكل (VIN)', $car->vin ?: '-'],
                    ['اللون', $car->color ?: '-'],
                    ['قراءة العداد في هذا الأمر', $order->odometer_reading !== null ? (string) $order->odometer_reading : '-'],
                ])),
                'url' => $user?->can('view_any_car') ? CarResource::getUrl('edit', ['record' => $car]) : null,
            ];
        }

        foreach ($order->suppliers() as $s) {
            $cards[] = [
                'kind' => 'المورد', 'name' => $s->name, 'badge' => null,
                'rows' => [
                    ['الهاتف', $s->phone ?: '-'],
                    ['العنوان', $s->address ?: '-'],
                    ['مشترياته في هذا الأمر', $money($s->purchasesTotal($order->id))],
                    ['المتبقي له في هذا الأمر', $money($s->purchasesTotal($order->id) - $s->paidTotal($order->id))],
                ],
                'url' => $user?->can('view_any_supplier') ? SupplierResource::getUrl('edit', ['record' => $s]) : null,
            ];
        }

        return $cards;
    }
}
