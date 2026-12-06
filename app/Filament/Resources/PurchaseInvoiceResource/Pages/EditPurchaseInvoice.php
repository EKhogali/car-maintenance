<?php

namespace App\Filament\Resources\PurchaseInvoiceResource\Pages;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\PurchaseInvoiceResource;
use App\Models\Account;
use App\Models\PurchaseInvoiceLine;
use App\Models\Setting;
use App\Models\Treasury;
use App\Support\Fmt;
use App\Support\SupplierPayments;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseInvoice extends EditRecord
{
    protected static string $resource = PurchaseInvoiceResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return false;
    }

    public function getSubheading(): ?string
    {
        $i = $this->getRecord();

        return 'الإجمالي ' . Fmt::money($i->total()) . ' د.ل — المدفوع ' . Fmt::money($i->paidTotal()) . ' د.ل — المتبقي للمورد ' . Fmt::money($i->remaining()) . ' د.ل';
    }

    protected function getHeaderActions(): array
    {
        $invoice = $this->getRecord();

        $unpaid = fn() => $invoice->lines()->with('part')->unpaid()->orderBy('id')->get();
        $label = fn(PurchaseInvoiceLine $l) => sprintf('%s — %s × %s = %s د.ل', $l->part?->name ?? 'بند', (float) $l->quantity + 0, Fmt::money($l->cost_price), Fmt::money($l->total()));
        $selected = fn(?array $ids) => round((float) PurchaseInvoiceLine::where('purchase_invoice_id', $invoice->id)->whereIn('id', $ids ?: [0])->unpaid()->get()->sum(fn($l) => $l->total()), 3);

        return [
            // الدفع للمورد من الفاتورة نفسها: تظهر القيمة المطلوبة (مجموع البنود غير المدفوعة المختارة)
            Actions\Action::make('pay_supplier')
                ->label('دفع للمورد')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->visible(fn() => auth()->user()?->can('create_treasury') && $invoice->lines()->unpaid()->exists())
                ->modalHeading('دفع للمورد ' . ($invoice->supplier?->name ?? ''))
                ->modalDescription('اختر البنود التي تريد دفع ثمنها. القيمة المطلوبة = مجموع تكلفة البنود المختارة (وهي كل غير المدفوع مختارة مسبقا). يُنشأ إذن صرف (مسودة) تؤكده ثم تطبعه.')
                ->modalWidth('2xl')
                ->fillForm(fn() => ['lines' => $unpaid()->pluck('id')->map(fn($id) => (string) $id)->all(), 'method' => 'cash_amount'])
                ->form([
                    Forms\Components\CheckboxList::make('lines')
                        ->label('البنود غير المدفوعة')
                        ->options(fn() => $unpaid()->mapWithKeys(fn($l) => [$l->id => $label($l)])->all())
                        ->bulkToggleable()
                        ->live()
                        ->required()
                        ->validationMessages(['required' => 'اختر بندا واحدا على الأقل']),
                    Forms\Components\Placeholder::make('total')
                        ->label('القيمة المطلوبة للمورد (مبلغ الدفعة)')
                        ->content(fn(callable $get) => Fmt::money($selected($get('lines'))) . ' د.ل'),
                    Forms\Components\Placeholder::make('account_info')
                        ->label('الحساب')
                        ->content(fn() => Account::find(Setting::partsExpenseAccountId())?->name ?? 'لم يُحدَّد حساب مصروفات قطع الغيار في الإعدادات العامة'),
                    Forms\Components\Select::make('method')
                        ->label('طريقة الدفع')
                        ->options(Treasury::PAYMENT_SPLIT)
                        ->required(),
                ])
                ->modalSubmitActionLabel('دفع')
                ->action(function (array $data) use ($invoice) {
                    if (! Setting::partsExpenseAccountId()) {
                        Notification::make()->title('حدّد حساب مصروفات قطع الغيار في الإعدادات العامة أولا')->danger()->send();

                        return;
                    }
                    try {
                        $receipt = SupplierPayments::payInvoiceLines($invoice->supplier, $invoice->id, $data['lines'] ?? [], $data['method']);
                    } catch (\Illuminate\Validation\ValidationException $e) {
                        Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                        return;
                    }
                    if (! $receipt) {
                        Notification::make()->title('لا توجد بنود غير مدفوعة في اختيارك')->warning()->send();

                        return;
                    }
                    Notification::make()->title('أُنشئ إذن الصرف (مسودة، يأخذ رقمه عند الاعتماد)، اكتب "وذلك عن" ثم أكّده واطبعه')->success()->send();
                    $this->redirect(ExpenseReceiptResource::getUrl('edit', ['record' => $receipt]));
                }),
        ];
    }
}
