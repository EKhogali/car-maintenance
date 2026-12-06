<?php

namespace App\Filament\Pages;

use App\Filament\Actions\PagePrintAction;
use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\Mechanic;
use App\Models\MechanicAccrual;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

/**
 * مستحقات الفنيين (مبدأ الاستحقاق): ما استحقه كل فني عن أوامر الصيانة التي غطى المحصَّل فيها نصيبه،
 * وما صُرف له بأذونات صرف مربوطة به، والرصيد المطلوب له. ولفني محدد: كشف حساب بالحركات والرصيد.
 */
class MechanicStatement extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $view = 'filament.pages.mechanic-statement';

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static ?int $navigationSort = 13;

    protected static ?string $title = 'كشف حساب فني';

    public ?array $filters = [];

    public static function getNavigationGroup(): ?string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return 'كشف حساب فني';
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('view_any_treasury');
    }

    public function mount(): void
    {
        $this->form->fill([
            'mechanic_id' => request()->query('mechanic_id'),
            'from' => null,
            'to' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('filters')
            ->columns(3)
            ->schema([
                Forms\Components\Select::make('mechanic_id')
                    ->label('الفني (اتركه فارغا لملخص أرصدة كل الفنيين)')
                    ->options(Mechanic::query()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->live(),
                Forms\Components\DatePicker::make('from')->label('من تاريخ')->live(),
                Forms\Components\DatePicker::make('to')->label('إلى تاريخ')->live(),
                Forms\Components\Toggle::make('include_drafts')
                    ->label('تضمين الإيصالات غير المؤكدة (المسودات)')
                    ->helperText('الافتراضي: المؤكدة فقط. الملغاة لا تدخل أبدا.')
                    ->live(),
            ]);
    }

    protected function payments()
    {
        return Treasury::query()->where('type', 'expense')->counted((bool) ($this->filters['include_drafts'] ?? false))->whereNotNull('mechanic_id');
    }

    /** ملخص كل الفنيين: المستحق والمدفوع والرصيد حتى تاريخ النهاية */
    public function getSummary(): array
    {
        $to = $this->filters['to'] ?? null;

        $accrued = MechanicAccrual::query()
            ->when($to, fn($q) => $q->whereDate('accrued_on', '<=', $to))
            ->selectRaw('mechanic_id, SUM(amount) total')->groupBy('mechanic_id')->pluck('total', 'mechanic_id');
        $paid = $this->payments()
            ->when($to, fn($q) => $q->whereDate('transaction_date', '<=', $to))
            ->selectRaw('mechanic_id, SUM(amount) total')->groupBy('mechanic_id')->pluck('total', 'mechanic_id');

        return Mechanic::query()->orderBy('name')->get()
            ->map(fn($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'url' => static::getUrl(['mechanic_id' => $m->id]),
                'accrued' => (float) ($accrued[$m->id] ?? 0),
                'paid' => (float) ($paid[$m->id] ?? 0),
                'balance' => (float) ($accrued[$m->id] ?? 0) - (float) ($paid[$m->id] ?? 0),
            ])
            ->filter(fn($r) => $r['accrued'] || $r['paid'])
            ->values()
            ->all();
    }

    /** كشف حساب فني: رصيد أول المدة ثم الاستحقاقات (له) والمدفوعات (صُرف له) بالتاريخ */
    public function getStatement(): ?array
    {
        $id = $this->filters['mechanic_id'] ?? null;
        if (!$id) {
            return null;
        }

        $from = $this->filters['from'] ?? null;
        $to = $this->filters['to'] ?? null;

        $opening = $from
            ? (float) MechanicAccrual::where('mechanic_id', $id)->whereDate('accrued_on', '<', $from)->sum('amount')
                - (float) $this->payments()->where('mechanic_id', $id)->whereDate('transaction_date', '<', $from)->sum('amount')
            : 0.0;

        $accruals = MechanicAccrual::with('maintenanceRecord.car.customer')->where('mechanic_id', $id)
            ->when($from, fn($q) => $q->whereDate('accrued_on', '>=', $from))
            ->when($to, fn($q) => $q->whereDate('accrued_on', '<=', $to))
            ->get()
            ->map(fn($a) => [
                'date' => $a->accrued_on?->toDateString(),
                'desc' => 'استحقاق عن أمر الصيانة رقم ' . $a->maintenance_record_id . ' — ' . ($a->maintenanceRecord?->car?->customer?->name ?? ''),
                'url' => MaintenanceRecordResource::getUrl('edit', ['record' => $a->maintenance_record_id]),
                'credit' => (float) $a->amount,
                'debit' => 0.0,
                'sort' => 0,
            ]);

        $payments = $this->payments()->where('mechanic_id', $id)
            ->when($from, fn($q) => $q->whereDate('transaction_date', '>=', $from))
            ->when($to, fn($q) => $q->whereDate('transaction_date', '<=', $to))
            ->get()
            ->map(fn($t) => [
                'date' => $t->transaction_date,
                'desc' => 'صرف بإيصال رقم ' . $t->display_no . ($t->purpose ? ' — وذلك عن: ' . $t->purpose : '') . ($t->maintenance_record_id ? ' — عن أمر صيانة رقم ' . $t->maintenance_record_id : ''),
                'url' => ExpenseReceiptResource::getUrl('view', ['record' => $t->id]),
                'credit' => 0.0,
                'debit' => (float) $t->amount,
                'sort' => 1,
            ]);

        $balance = $opening;
        $lines = $accruals->concat($payments)
            ->sortBy([['date', 'asc'], ['sort', 'asc']])
            ->values()
            ->map(function ($r) use (&$balance) {
                $balance += $r['credit'] - $r['debit'];
                $r['balance'] = $balance;
                $r['date'] = Fmt::date($r['date']);

                return $r;
            })
            ->all();

        return [
            'mechanic' => Mechanic::find($id),
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'lines' => $lines,
            'credit' => collect($lines)->sum('credit'),
            'debit' => collect($lines)->sum('debit'),
            'closing' => $balance,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            PagePrintAction::make('print_statement')
                ->label('طباعة')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->savePdf()
                ->content(fn() => view('reports.mechanic-statement', [
                    'summary' => $this->getSummary(),
                    'statement' => $this->getStatement(),
                    'to' => $this->filters['to'] ?? null,
                    'print' => true,
                ])),
        ];
    }
}
