<?php

namespace App\Filament\Pages;

use App\Filament\Actions\PagePrintAction;
use App\Models\Treasury;
use App\Models\User;
use Filament\Forms;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * تقرير الخزينة: كل أوامر القبض والصرف مع فلاتر (الفترة، النوع، الحالة، الحساب، طريقة الدفع،
 * المستخدم، الارتباط بأمر صيانة، الوسوم)، وإجماليات القبض والصرف والصافي، وطباعة التقرير بنفس الفلاتر.
 * (حلت محل صفحة "التقرير المالي" القديمة التي كانت معطلة؛ الرابط admin/financial-report نفسه.)
 */
class FinancialReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $view = 'filament.pages.financial-report';

    protected static ?string $navigationIcon = 'heroicon-o-chart-pie';

    protected static ?int $navigationSort = 10;

    protected static ?string $title = 'تقرير الخزينة';

    public static function getNavigationGroup(): ?string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return 'تقرير الخزينة';
    }

    /** التقرير يعرض كل حركات الخزينة، فيظهر فقط لمن يملك صلاحية عرض الخزينة */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('view_any_treasury');
    }

    public function table(Table $table): Table
    {
        $splitColumns = [];
        foreach (Treasury::PAYMENT_SPLIT as $field => $label) {
            $splitColumns[] = Tables\Columns\TextColumn::make($field)
                ->label($label)
                ->numeric(3)
                ->toggleable(isToggledHiddenByDefault: true);
        }

        return $table
            ->query(Treasury::query()->with(['account', 'maintenanceRecord.car.customer', 'creator']))
            ->columns([
                Tables\Columns\TextColumn::make('serial_no')->label('الرقم التسلسلي')->placeholder('مسودة')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('transaction_date')->label('التاريخ')->date()->sortable(),
                Tables\Columns\TextColumn::make('type')->label('النوع')->badge()
                    ->formatStateUsing(fn($state) => $state === 'income' ? 'قبض' : 'صرف')
                    ->color(fn($state) => $state === 'income' ? 'success' : 'danger'),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn($state) => Treasury::statusLabels()[$state] ?? $state)
                    ->color(fn($state) => match ($state) {
                        Treasury::STATUS_CONFIRMED => 'success',
                        Treasury::STATUS_CANCELLED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('account.name')->label('الحساب')->searchable(),
                Tables\Columns\TextColumn::make('maintenance_record_id')->label('أمر الصيانة / الزبون')
                    ->formatStateUsing(fn($state, Treasury $record) => '#' . $state . ' — ' . ($record->maintenanceRecord?->car?->customer?->name ?? '-'))
                    ->placeholder('-')
                    ->wrap(),
                Tables\Columns\TextColumn::make('amount')->label('المبلغ')->numeric(3)->sortable(),
                ...$splitColumns,
                Tables\Columns\TextColumn::make('creator.name')->label('أنشأه')->toggleable(),
                Tables\Columns\TextColumn::make('note')->label('ملاحظات')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('period')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ')->default(now()->startOfMonth()),
                        Forms\Components\DatePicker::make('to')->label('إلى تاريخ')->default(now()),
                    ])
                    ->columns(2)
                    ->query(fn(Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '>=', $d))
                        ->when($data['to'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '<=', $d)))
                    ->indicateUsing(fn(array $data) => static::periodLabel($data)),

                Tables\Filters\SelectFilter::make('type')
                    ->label('النوع')
                    ->options(['income' => 'قبض', 'expense' => 'صرف']),

                // الافتراضي: كل شيء عدا الملغي (مثل باقي التقارير)
                Tables\Filters\SelectFilter::make('status')
                    ->label('الحالة')
                    ->multiple()
                    ->options(Treasury::statusLabels())
                    ->default([Treasury::STATUS_CONFIRMED]), // الافتراضي المؤكدة فقط؛ أضف "مسودة" لتضمين غير المؤكدة

                Tables\Filters\SelectFilter::make('account_id')
                    ->label('الحساب')
                    ->relationship('account', 'name')
                    ->multiple()
                    ->preload(),

                Tables\Filters\SelectFilter::make('payment_method')
                    ->label('طريقة الدفع')
                    ->options(Treasury::PAYMENT_SPLIT)
                    ->query(fn(Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn($q, $field) => array_key_exists($field, Treasury::PAYMENT_SPLIT) ? $q->where($field, '>', 0) : $q
                    )),

                Tables\Filters\SelectFilter::make('created_by')
                    ->label('المستخدم (أنشأ الإيصال)')
                    ->options(fn() => User::query()->orderBy('name')->pluck('name', 'id')->all()),

                Tables\Filters\TernaryFilter::make('linked_order')
                    ->label('مرتبط بأمر صيانة')
                    ->trueLabel('المرتبط بأمر صيانة')
                    ->falseLabel('غير المرتبط')
                    ->queries(
                        true: fn(Builder $q) => $q->whereNotNull('maintenance_record_id'),
                        false: fn(Builder $q) => $q->whereNull('maintenance_record_id'),
                    ),
            ])
            ->filtersLayout(Tables\Enums\FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(4)
            ->defaultSort('transaction_date', 'desc')
            ->paginated([25, 50, 100]);
    }

    public static function periodLabel(array $data): ?string
    {
        $from = filled($data['from'] ?? null) ? Carbon::parse($data['from'])->format(\App\Support\Fmt::DATE) : null;
        $to = filled($data['to'] ?? null) ? Carbon::parse($data['to'])->format(\App\Support\Fmt::DATE) : null;

        return match (true) {
            $from && $to => "الفترة: من {$from} إلى {$to}",
            (bool) $from => "من {$from}",
            (bool) $to => "حتى {$to}",
            default => null,
        };
    }

    /** إجماليات كل الصفوف المطابقة للفلاتر والبحث (وليس الصفحة الحالية فقط) */
    public function getTotals(): array
    {
        $base = $this->getFilteredTableQuery()->reorder();

        $sum = fn(string $type, string $column) => (float) (clone $base)->where('type', $type)->sum($column);

        $split = [];
        foreach (Treasury::PAYMENT_SPLIT as $field => $label) {
            $split[$label] = ['income' => $sum('income', $field), 'expense' => $sum('expense', $field)];
        }

        $income = $sum('income', 'amount');
        $expense = $sum('expense', 'amount');

        // الخصم المكتسب من الموردين: إيراد غير نقدي (لا يدخل الخزينة)، يُعرض منفصلا للفترة المختارة
        $period = $this->tableFilters['period'] ?? [];
        $earned = (float) \App\Models\MaintenanceRecord::query()
            ->when($period['from'] ?? null, fn($q, $d) => $q->whereDate('service_date', '>=', $d))
            ->when($period['to'] ?? null, fn($q, $d) => $q->whereDate('service_date', '<=', $d))
            ->sum('earned_discount');

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
            'earned_discount' => $earned,
            'income_count' => (clone $base)->where('type', 'income')->count(),
            'expense_count' => (clone $base)->where('type', 'expense')->count(),
            'split' => $split,
        ];
    }

    /** وصف الفلاتر المطبقة بالعربية، يظهر في رأس التقرير المطبوع */
    public function getFiltersDescription(): array
    {
        return collect($this->getTable()->getFilters())
            ->flatMap(fn($filter) => $filter->getIndicators())
            ->map(fn($indicator) => $indicator instanceof Tables\Filters\Indicator ? $indicator->getLabel() : (string) $indicator)
            ->filter()
            ->values()
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            PagePrintAction::make('print_report')
                ->label('طباعة التقرير')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->elementId('treasury-report')
                ->orientation('landscape')
                ->filename(fn() => 'treasury_report_' . now()->format('Ymd_His'))
                ->savePdf()
                ->content(fn() => view('treasury-report', [
                    'rows' => $this->getFilteredSortedTableQuery()->get(),
                    'totals' => $this->getTotals(),
                    'filters' => $this->getFiltersDescription(),
                ])),
        ];
    }
}
