<?php

namespace App\Filament\Pages;

use App\Filament\Actions\PrintAction;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\Car;
use App\Models\CarMake;
use App\Models\Customer;
use App\Models\MaintenanceRecord;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * تقارير أوامر الصيانة: يختار المستخدم أمر الصيانة بالفلاتر (الزبون، الفترة، الشركة المصنعة، السيارة، الفني)
 * ثم يطبع التقرير المطلوب لهذا الأمر: فاتورة الزبون، فاتورة الفني، التقرير المالي الداخلي.
 */
class MaintenanceReports extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $view = 'filament.pages.maintenance-reports';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $title = 'تقارير أوامر الصيانة';

    public static function getNavigationLabel(): string
    {
        return 'تقارير أوامر الصيانة';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('page_MaintenanceReports') || $user?->can('view_any_maintenance::record'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(MaintenanceRecord::query()->with(['car.customer', 'mechanic', 'services.serviceType', 'partUsages.part']))
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('رقم الأمر')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('service_date')->label('تاريخ الصيانة')->sortable()
                    ->formatStateUsing(fn($state) => Fmt::date($state)),
                Tables\Columns\TextColumn::make('car.customer.name')->label('الزبون')->searchable(),
                Tables\Columns\TextColumn::make('car')->label('السيارة')
                    ->state(fn(MaintenanceRecord $r) => trim(($r->car?->make ?? '-') . ' ' . ($r->car?->model ?? '') . ' — ' . ($r->car?->license_plate ?? '-')))
                    ->wrap()
                    ->extraAttributes(['style' => 'min-width: 16rem; white-space: normal;']),
                Tables\Columns\TextColumn::make('mechanic.name')->label('الفني'),
                Tables\Columns\TextColumn::make('due')->label('قيمة العمل')
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل'),
            ])
            ->filters([
                Tables\Filters\Filter::make('customer')
                    ->form([
                        Forms\Components\Select::make('customer_id')
                            ->label('الزبون')
                            ->searchable()
                            ->getSearchResultsUsing(fn(string $search) => Customer::query()
                                ->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")
                                ->limit(30)->pluck('name', 'id'))
                            ->getOptionLabelUsing(fn($value) => Customer::find($value)?->name),
                    ])
                    ->query(fn(Builder $query, array $data) => $query->when(
                        $data['customer_id'] ?? null,
                        fn($q, $id) => $q->whereHas('car', fn($c) => $c->where('customer_id', $id))
                    ))
                    ->indicateUsing(fn(array $data) => ($data['customer_id'] ?? null)
                        ? 'الزبون: ' . Customer::find($data['customer_id'])?->name : null),

                Tables\Filters\Filter::make('period')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('to')->label('إلى تاريخ'),
                    ])
                    ->columns(2)
                    ->query(fn(Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn($q, $d) => $q->whereDate('service_date', '>=', $d))
                        ->when($data['to'] ?? null, fn($q, $d) => $q->whereDate('service_date', '<=', $d)))
                    ->indicateUsing(fn(array $data) => FinancialReport::periodLabel($data)),

                Tables\Filters\SelectFilter::make('make')
                    ->label('الشركة المصنعة')
                    ->options(fn() => CarMake::options())
                    ->searchable()
                    ->query(fn(Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn($q, $make) => $q->whereHas('car', fn($c) => $c->where('make', $make))
                    )),

                Tables\Filters\Filter::make('car')
                    ->form([
                        Forms\Components\Select::make('car_id')
                            ->label('السيارة')
                            ->searchable()
                            ->getSearchResultsUsing(fn(string $search) => Car::query()
                                ->where('license_plate', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%")->orWhere('vin', 'like', "%{$search}%")
                                ->limit(30)->get()->mapWithKeys(fn($c) => [$c->id => trim("{$c->make} {$c->model} — {$c->license_plate}")]))
                            ->getOptionLabelUsing(fn($value) => ($c = Car::find($value)) ? trim("{$c->make} {$c->model} — {$c->license_plate}") : null),
                    ])
                    ->query(fn(Builder $query, array $data) => $query->when($data['car_id'] ?? null, fn($q, $id) => $q->where('car_id', $id)))
                    ->indicateUsing(fn(array $data) => ($data['car_id'] ?? null) ? 'سيارة محددة' : null),

                Tables\Filters\SelectFilter::make('mechanic_id')
                    ->label('الفني')
                    ->relationship('mechanic', 'name')
                    ->searchable()
                    ->preload(),

                Tables\Filters\SelectFilter::make('status')
                    ->label('حالة الأمر')
                    ->options(MaintenanceRecord::statusLabels()),
            ])
            ->filtersLayout(Tables\Enums\FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->actions([
                PrintAction::make('customer_invoice')
                    ->label('فاتورة الزبون')
                    ->icon('heroicon-o-printer')
                    ->preview()
                    ->content(fn($record) => view('customer-invoice', ['record' => $record])),

                PrintAction::make('mechanic_invoice')
                    ->label('فاتورة الفني')
                    ->icon('heroicon-o-document-text')
                    ->preview()
                    ->visible(fn($record) => filled($record->mechanic_id))
                    ->content(fn($record) => view('mechanic-invoice', [
                        'record' => $record,
                        'mechanicPct' => $record->mechanic_pct ?: ($record->mechanic?->work_pct ?? 0),
                    ])),

                PrintAction::make('financial_report')
                    ->label('التقرير المالي')
                    ->icon('heroicon-o-chart-bar')
                    ->preview()
                    ->content(fn($record) => view('internal-financial-summary', ['record' => $record])),

                Tables\Actions\Action::make('open_order')
                    ->label('فتح الأمر')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn($record) => MaintenanceRecordResource::getUrl('edit', ['record' => $record])),
            ])
            ->actionsPosition(Tables\Enums\ActionsPosition::BeforeColumns)
            ->defaultSort('id', 'desc');
    }
}
