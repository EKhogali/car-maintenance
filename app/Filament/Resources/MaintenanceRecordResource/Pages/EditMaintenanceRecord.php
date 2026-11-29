<?php

namespace App\Filament\Resources\MaintenanceRecordResource\Pages;

use App\Filament\Actions\PagePrintAction;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\Account;
use App\Models\Supplier;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditMaintenanceRecord extends EditRecord
{
    protected static string $resource = MaintenanceRecordResource::class;

    /** تبويب "قطع الغيار" (التكلفة والزيادة والمورد) يظهر بجانب بيانات الأمر بدل أسفل الصفحة حتى لا يُفقد */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'بيانات أمر الصيانة';
    }

    /** أزرار ذكية: الزبون، المتبقي، إيصالات هذا الأمر ومجموعها، إضافة دفعة، والموردون (فاتورة وصرف) */
    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $customer = $record->car?->customer;
        $receipts = Treasury::query()->where('maintenance_record_id', $record->id)->where('type', 'income')->effective();
        $count = (clone $receipts)->count();
        $paid = (float) (clone $receipts)->sum('amount');
        $remaining = $record->remainingAmount();

        return [
            Actions\Action::make('go_customer')
                ->label($customer ? 'الزبون: ' . $customer->name : 'الزبون')
                ->icon('heroicon-o-user')
                ->color('gray')
                ->outlined()
                ->visible(fn() => $customer && auth()->user()?->can('view_any_customer'))
                ->url(fn() => CustomerResource::getUrl('edit', ['record' => $customer])),

            Actions\Action::make('remaining')
                ->label($record->isLegacy()
                    ? 'المتبقي على الزبون: مسدد قبل تشغيل النظام'
                    : 'المتبقي على الزبون: ' . Fmt::money($remaining) . ' د.ل')
                ->icon('heroicon-o-scale')
                ->color($remaining > 0 ? 'danger' : 'success')
                ->outlined()
                ->disabled(),

            Actions\Action::make('receipts')
                ->label('الإيصالات (' . Fmt::money($paid) . ' د.ل)')
                ->badge($count)
                ->icon('heroicon-o-receipt-percent')
                ->color('gray')
                ->outlined()
                ->visible(fn() => auth()->user()?->can('view_any_treasury'))
                ->url(IncomeReceiptResource::getUrl('index', [
                    'tableFilters' => ['maintenance_record' => ['maintenance_record_id' => $record->id]],
                ])),

            Actions\Action::make('add_payment')
                ->label('إضافة دفعة')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn() => auth()->user()?->can('create_treasury'))
                ->url(IncomeReceiptResource::getUrl('create', ['maintenance_record_id' => $record->id])),

            ...$this->supplierActions(),
        ];
    }

    /** لكل مورد في هذا الأمر: طباعة فاتورة المورد، وصرف قيمته من الخزينة بإيصال يحسبه النظام */
    protected function supplierActions(): array
    {
        $record = $this->getRecord();
        $actions = [];

        foreach ($record->suppliers() as $supplier) {
            $actions[] = PagePrintAction::make('supplier_invoice_' . $supplier->id)
                ->label('فاتورة المورد: ' . $supplier->name)
                ->icon('heroicon-o-printer')
                ->content(fn() => view('supplier-invoice', [
                    'order' => $record->loadMissing('car.customer'),
                    'supplier' => $supplier,
                    'lines' => $record->partUsages()->with('part')->where('supplier_id', $supplier->id)->get(),
                    'paid' => $supplier->paidTotal($record->id),
                ]));

            $due = round($supplier->purchasesTotal($record->id) - $supplier->paidTotal($record->id), 3);

            $actions[] = Actions\Action::make('pay_supplier_' . $supplier->id)
                ->label($due > 0
                    ? 'صرف للمورد ' . $supplier->name . ': ' . Fmt::money($due) . ' د.ل'
                    : 'المورد ' . $supplier->name . ': لا يوجد مبلغ للصرف')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->disabled($due <= 0)
                ->visible(fn() => auth()->user()?->can('create_treasury'))
                ->modalHeading('صرف قيمة قطع المورد ' . $supplier->name)
                ->modalDescription('ينشئ النظام إيصال صرف (مسودة) من الخزينة بمبلغ ' . Fmt::money($due)
                    . ' د.ل، وهو قيمة القطع المشتراة من هذا المورد لهذا الأمر بسعر التكلفة مطروحا منها ما صُرف له سابقا. بعد ذلك تؤكد الإيصال وتطبعه.')
                ->form([
                    Forms\Components\Select::make('account_id')
                        ->label('الحساب')
                        ->options(fn() => Account::query()->orderBy('name')->pluck('name', 'id'))
                        ->default(fn() => Account::query()->orderBy('id')->value('id'))
                        ->required(),
                    Forms\Components\Select::make('method')
                        ->label('طريقة الدفع')
                        ->options(Treasury::PAYMENT_SPLIT)
                        ->default('cash_amount')
                        ->required(),
                ])
                ->modalSubmitActionLabel('إنشاء إيصال الصرف')
                ->action(function (array $data) use ($supplier, $record) {
                    // يُعاد الحساب لحظة الضغط حتى لا يتكرر الصرف
                    $amount = round($supplier->purchasesTotal($record->id) - $supplier->paidTotal($record->id), 3);
                    if ($amount <= 0) {
                        Notification::make()->title('لا يوجد مبلغ متبق لهذا المورد')->warning()->send();

                        return;
                    }

                    $receipt = Treasury::create([
                        'type' => 'expense',
                        'account_id' => $data['account_id'],
                        'maintenance_record_id' => $record->id,
                        'supplier_id' => $supplier->id,
                        'amount' => $amount,
                        $data['method'] => $amount,
                        'transaction_date' => now()->toDateString(),
                        'purpose' => 'قيمة قطع غيار لأمر الصيانة رقم ' . $record->id . ' من المورد ' . $supplier->name,
                    ]);

                    Notification::make()->title('أُنشئ إيصال الصرف رقم ' . $receipt->id . '، أكّده ثم اطبعه')->success()->send();
                    $this->redirect(ExpenseReceiptResource::getUrl('view', ['record' => $receipt]));
                });
        }

        return $actions ? [Actions\ActionGroup::make($actions)->label('الموردون')->icon('heroicon-o-building-storefront')->button()->color('gray')] : [];
    }
}
