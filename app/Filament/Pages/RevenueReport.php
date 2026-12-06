<?php

namespace App\Filament\Pages;

use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\MaintenanceRecord;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

/**
 * إيراد الخدمات ومكسب قطع الغيار حسب الفترة:
 * - إيراد الخدمات = إجمالي الخدمات − الخصم المسموح
 * - مكسب القطع = مجموع القيمة المضافة على القطع (سعر الزبون − التكلفة) × الكمية
 * يُحتسب لأوامر الصيانة بتاريخ الخدمة في الفترة (كلها، أو المقفلة فقط).
 */
class RevenueReport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $view = 'filament.pages.revenue-report';

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $title = 'إيراد الخدمات ومكسب القطع';

    public ?array $filters = [];

    public static function getNavigationLabel(): string
    {
        return 'إيراد الخدمات ومكسب القطع';
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('view_any_treasury');
    }

    public function mount(): void
    {
        $this->form->fill(['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString(), 'closed_only' => false]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('filters')->columns(3)->schema([
            Forms\Components\DatePicker::make('from')->label('من تاريخ')->live(),
            Forms\Components\DatePicker::make('to')->label('إلى تاريخ')->live(),
            Forms\Components\Toggle::make('closed_only')->label('الأوامر المقفلة (المرحَّلة) فقط')->live(),
        ]);
    }

    /** @return array{rows:\Illuminate\Support\Collection, services:float, parts:float, total:float, count:int, months:\Illuminate\Support\Collection} */
    public function getReport(): array
    {
        $from = $this->filters['from'] ?? null;
        $to = $this->filters['to'] ?? null;

        $profit = DB::table('maintenance_record_parts')
            ->selectRaw('maintenance_record_id, SUM((unit_price - COALESCE(cost_price, unit_price)) * quantity) AS parts_profit')
            ->groupBy('maintenance_record_id');

        $rows = MaintenanceRecord::query()
            ->leftJoinSub($profit, 'pp', 'pp.maintenance_record_id', '=', 'maintenance_records.id')
            ->with('car.customer')
            ->when($from, fn($q) => $q->whereDate('maintenance_records.service_date', '>=', $from))
            ->when($to, fn($q) => $q->whereDate('maintenance_records.service_date', '<=', $to))
            ->when($this->filters['closed_only'] ?? false, fn($q) => $q->whereNotNull('maintenance_records.closed_at'))
            ->selectRaw('maintenance_records.*, GREATEST(COALESCE(maintenance_records.services_total, 0) - COALESCE(maintenance_records.discount, 0), 0) AS services_revenue, COALESCE(pp.parts_profit, 0) AS parts_profit_calc')
            ->orderByDesc('maintenance_records.service_date')
            ->orderByDesc('maintenance_records.id')
            ->get();

        $services = round((float) $rows->sum('services_revenue'), 3);
        $parts = round((float) $rows->sum('parts_profit_calc'), 3);

        return [
            'rows' => $rows,
            'services' => $services,
            'parts' => $parts,
            'total' => round($services + $parts, 3),
            'count' => $rows->count(),
            'months' => $rows->groupBy(fn($r) => substr((string) $r->service_date, 0, 7))->map(fn($g) => [
                'services' => round((float) $g->sum('services_revenue'), 3),
                'parts' => round((float) $g->sum('parts_profit_calc'), 3),
                'count' => $g->count(),
            ])->sortKeysDesc(),
        ];
    }

    public function orderUrl(int $id): string
    {
        return MaintenanceRecordResource::getUrl('edit', ['record' => $id]);
    }
}
