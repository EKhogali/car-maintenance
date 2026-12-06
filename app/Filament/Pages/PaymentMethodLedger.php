<?php

namespace App\Filament\Pages;

use App\Filament\Actions\PagePrintAction;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\PaymentMethodAccount;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

/**
 * الأستاذ المساعد لحسابات طرق الدفع (نقدي، صك، حوالة، بطاقة):
 * رصيد أول المدة، ثم كل حركة بتاريخها والزبون ورقم الإيصال وإجماليه ورقم أمر الصيانة، والمدين والدائن والرصيد.
 * كل قيمة رابط للإيصال أو الزبون أو أمر الصيانة، مع الطباعة والتصدير.
 */
class PaymentMethodLedger extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $view = 'filament.pages.payment-method-ledger';

    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?int $navigationSort = 11;

    protected static ?string $title = 'الأستاذ المساعد لطرق الدفع';

    public ?array $filters = [];

    public static function getNavigationGroup(): ?string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return 'حسابات طرق الدفع';
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('view_any_treasury');
    }

    public function mount(): void
    {
        $this->form->fill([
            'method' => request()->query('method', 'cash_amount'),
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('filters')
            ->columns(3)
            ->schema([
                Forms\Components\Select::make('method')
                    ->label('الحساب (طريقة الدفع)')
                    ->options(PaymentMethodAccount::query()->pluck('name', 'method'))
                    ->required()
                    ->live(),
                Forms\Components\DatePicker::make('from')->label('من تاريخ')->live(),
                Forms\Components\DatePicker::make('to')->label('إلى تاريخ')->live(),
                Forms\Components\Toggle::make('include_drafts')
                    ->label('تضمين الإيصالات غير المؤكدة (المسودات)')
                    ->helperText('الافتراضي: المؤكدة فقط. الملغاة لا تدخل أبدا.')
                    ->live(),
            ]);
    }

    public function account(): PaymentMethodAccount
    {
        Treasury::$includeDraftsInReports = (bool) ($this->filters['include_drafts'] ?? false);

        return PaymentMethodAccount::firstWhere('method', $this->filters['method'] ?? 'cash_amount')
            ?? PaymentMethodAccount::firstOrFail();
    }

    /** بيانات الكشف: الرصيد الافتتاحي للفترة، والحركات، والإجماليات */
    public function getLedger(): array
    {
        $account = $this->account();
        $method = $account->method;
        $from = $this->filters['from'] ?? null;
        $to = $this->filters['to'] ?? null;

        $opening = $account->balanceBefore($from);

        $rows = $account->movements()
            ->with(['maintenanceRecord.car.customer', 'supplier', 'mechanic'])
            ->when($from, fn($q) => $q->whereDate('transaction_date', '>=', $from))
            ->when($to, fn($q) => $q->whereDate('transaction_date', '<=', $to))
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $balance = $opening;
        $debit = 0;
        $credit = 0;
        $lines = [];
        foreach ($rows as $r) {
            $in = $r->type === 'income' ? (float) $r->{$method} : 0;
            $out = $r->type === 'expense' ? (float) $r->{$method} : 0;
            $balance += $in - $out;
            $debit += $in;
            $credit += $out;
            $customer = $r->maintenanceRecord?->car?->customer;

            $lines[] = [
                'date' => Fmt::date($r->transaction_date),
                'receipt_id' => $r->display_no,
                'receipt_url' => ($r->type === 'income' ? IncomeReceiptResource::class : ExpenseReceiptResource::class)::getUrl('view', ['record' => $r->id]),
                'type' => $r->type === 'income' ? 'قبض' : 'صرف',
                'party' => $customer?->name ?? $r->supplier?->name ?? $r->mechanic?->name ?? '-',
                'party_url' => $customer ? CustomerResource::getUrl('edit', ['record' => $customer->id]) : null,
                'order_id' => $r->maintenance_record_id,
                'order_url' => $r->maintenance_record_id ? MaintenanceRecordResource::getUrl('edit', ['record' => $r->maintenance_record_id]) : null,
                'purpose' => $r->purpose ?: $r->note,
                'status' => Treasury::statusLabels()[$r->status] ?? $r->status,
                'total' => (float) $r->amount,
                'debit' => $in,
                'credit' => $out,
                'balance' => $balance,
            ];
        }

        return [
            'account' => $account,
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'lines' => $lines,
            'debit' => $debit,
            'credit' => $credit,
            'closing' => $balance,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            PagePrintAction::make('print_ledger')
                ->label('طباعة الكشف')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->savePdf()
                ->filename(fn() => 'ledger_' . now()->format('Ymd_His'))
                ->content(fn() => view('reports.payment-method-ledger', ['ledger' => $this->getLedger(), 'print' => true])),

            Action::make('export_ledger')
                ->label('تصدير Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->outlined()
                ->action(function () {
                    $l = $this->getLedger();

                    $rows = [['', '', '', 'رصيد أول المدة', '', '', '', '', '', round($l['opening'], 3)]];
                    foreach ($l['lines'] as $r) {
                        $rows[] = [$r['date'], $r['receipt_id'], $r['type'], $r['party'], $r['order_id'], $r['purpose'],
                            round($r['total'], 3), round($r['debit'], 3), round($r['credit'], 3), round($r['balance'], 3)];
                    }
                    $rows[] = ['', '', '', 'الإجمالي / رصيد آخر المدة', '', '', '', round($l['debit'], 3), round($l['credit'], 3), round($l['closing'], 3)];

                    return \App\Support\XlsxExport::download(
                        'كشف ' . $l['account']->name . ' ' . now()->format('Y-m-d His'),
                        ['التاريخ', 'رقم الإيصال', 'النوع', 'الزبون / الجهة', 'أمر الصيانة', 'وذلك عن', 'إجمالي الإيصال', 'مدين (قبض)', 'دائن (صرف)', 'الرصيد'],
                        $rows,
                        [['كشف حساب: ' . $l['account']->name, 'من ' . Fmt::date($l['from']), 'إلى ' . Fmt::date($l['to'])]],
                    );
                }),
        ];
    }
}
