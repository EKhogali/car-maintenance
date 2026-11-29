<?php

namespace App\Filament\Pages;

use App\Filament\Actions\PagePrintAction;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\Account;
use App\Support\Fmt;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

/**
 * كشف حركة حساب من دليل الحسابات: رصيد أول المدة (الرصيد الافتتاحي + ما قبل الفترة)،
 * ثم كل إيصال غير ملغى على الحساب بالمدين والدائن والرصيد، مع الطباعة والتصدير.
 * الحساب المدين (مصروف، أصول) يزيد بإيصالات الصرف، والدائن (إيراد، خصوم، حقوق ملكية) يزيد بإيصالات القبض.
 */
class AccountStatement extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $view = 'filament.pages.account-statement';

    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?int $navigationSort = 12;

    protected static ?string $title = 'كشف حركة حساب';

    public ?array $filters = [];

    public static function getNavigationGroup(): ?string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return 'كشف حركة حساب';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('view_any_account') || $user?->can('view_any_treasury'));
    }

    public function mount(): void
    {
        $account = Account::find(request()->query('account')) ?? Account::orderBy('name')->first();

        $this->form->fill([
            'account' => $account?->id,
            'from' => ($account?->opening_date ?? now()->startOfYear())->toDateString(),
            'to' => now()->toDateString(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('filters')
            ->columns(3)
            ->schema([
                Forms\Components\Select::make('account')
                    ->label('الحساب')
                    ->options(fn() => Account::orderBy('name')->get()
                        ->mapWithKeys(fn(Account $a) => [$a->id => $a->name . ' (' . (Account::typeLabels()[$a->type] ?? 'غير محدد') . ')']))
                    ->searchable()
                    ->required()
                    ->live(),
                Forms\Components\DatePicker::make('from')->label('من تاريخ')->live(),
                Forms\Components\DatePicker::make('to')->label('إلى تاريخ')->live(),
            ]);
    }

    public function account(): ?Account
    {
        return Account::find($this->filters['account'] ?? null);
    }

    /** بيانات الكشف: رصيد أول المدة، والحركات، والإجماليات */
    public function getStatement(): ?array
    {
        $account = $this->account();
        if (! $account) {
            return null;
        }
        $from = $this->filters['from'] ?? null;
        $to = $this->filters['to'] ?? null;
        $creditNature = $account->isCreditNature();

        $opening = $account->balanceBefore($from);

        $rows = $account->movements()
            ->with(['maintenanceRecord.car.customer', 'supplier', 'mechanic'])
            ->when($from, fn($q) => $q->whereDate('transaction_date', '>=', $from))
            ->when($to, fn($q) => $q->whereDate('transaction_date', '<=', $to))
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $balance = $opening;
        $totalDebit = 0;
        $totalCredit = 0;
        $lines = [];
        foreach ($rows as $r) {
            $amount = (float) $r->amount;
            // من جهة الحساب: إيصال الصرف مدين، وإيصال القبض دائن
            $debit = $r->type === 'expense' ? $amount : 0;
            $credit = $r->type === 'income' ? $amount : 0;
            $balance += $creditNature ? $credit - $debit : $debit - $credit;
            $totalDebit += $debit;
            $totalCredit += $credit;
            $customer = $r->maintenanceRecord?->car?->customer;

            $lines[] = [
                'date' => Fmt::date($r->transaction_date),
                'receipt_id' => $r->id,
                'receipt_url' => ($r->type === 'income' ? IncomeReceiptResource::class : ExpenseReceiptResource::class)::getUrl('view', ['record' => $r->id]),
                'type' => $r->type === 'income' ? 'قبض' : 'صرف',
                'party' => $customer?->name ?? $r->supplier?->name ?? $r->mechanic?->name ?? '-',
                'party_url' => $customer ? CustomerResource::getUrl('edit', ['record' => $customer->id]) : null,
                'order_id' => $r->maintenance_record_id,
                'order_url' => $r->maintenance_record_id ? MaintenanceRecordResource::getUrl('edit', ['record' => $r->maintenance_record_id]) : null,
                'purpose' => $r->purpose ?: $r->note,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
            ];
        }

        return [
            'account' => $account,
            'type_label' => Account::typeLabels()[$account->type] ?? 'غير محدد',
            'nature' => $creditNature ? 'دائن' : 'مدين',
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'opening_balance' => (float) $account->opening_balance,
            'opening_date' => $account->opening_date ? Fmt::date($account->opening_date) : null,
            'lines' => $lines,
            'debit' => $totalDebit,
            'credit' => $totalCredit,
            'closing' => $balance,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            PagePrintAction::make('print_statement')
                ->label('طباعة الكشف')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->savePdf()
                ->filename(fn() => 'account_' . now()->format('Ymd_His'))
                ->content(fn() => view('reports.account-statement', ['st' => $this->getStatement(), 'print' => true])),

            Action::make('export_statement')
                ->label('تصدير Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->outlined()
                ->action(function () {
                    $s = $this->getStatement();
                    if (! $s) {
                        return null;
                    }

                    $rows = [['', '', '', 'رصيد أول المدة', '', '', '', '', round($s['opening'], 3)]];
                    foreach ($s['lines'] as $r) {
                        $rows[] = [$r['date'], $r['receipt_id'], $r['type'], $r['party'], $r['order_id'], $r['purpose'],
                            round($r['debit'], 3), round($r['credit'], 3), round($r['balance'], 3)];
                    }
                    $rows[] = ['', '', '', 'الإجمالي / رصيد آخر المدة', '', '', round($s['debit'], 3), round($s['credit'], 3), round($s['closing'], 3)];

                    return \App\Support\XlsxExport::download(
                        'كشف حساب ' . $s['account']->name . ' ' . now()->format('Y-m-d His'),
                        ['التاريخ', 'رقم الإيصال', 'النوع', 'الزبون / الجهة', 'أمر الصيانة', 'وذلك عن', 'مدين (صرف)', 'دائن (قبض)', 'الرصيد'],
                        $rows,
                        [['كشف حساب: ' . $s['account']->name . ' (' . $s['type_label'] . ')', 'من ' . Fmt::date($s['from']), 'إلى ' . Fmt::date($s['to'])]],
                    );
                }),
        ];
    }
}
