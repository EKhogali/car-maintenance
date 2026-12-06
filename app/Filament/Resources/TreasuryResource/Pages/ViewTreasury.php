<?php

namespace App\Filament\Resources\TreasuryResource\Pages;

use App\Filament\Resources\TreasuryResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

/** عرض الإيصال (للمؤكد والملغي اللذين لا يُعدلان) مع أزرار الانتقال */
class ViewTreasury extends ViewRecord
{
    use Concerns\HasReceiptNavigation;

    protected static string $resource = TreasuryResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // بعد "تأكيد وطباعة" نصل هنا بـ ?print=1 فتُفتح نافذة الطباعة مباشرة
        if (request()->boolean('print') && $this->getRecord()->isConfirmed()) {
            $this->defaultAction = 'print_receipt';
        }
    }

    protected function getHeaderActions(): array
    {
        // "كل حركات الخزينة" عرض فقط: الطباعة والانتقال، بلا تأكيد أو إلغاء أو تعديل
        if (static::getResource()::receiptType() === null) {
            $keep = ['print_receipt', 'print_receipt_2'];
            $workflow = array_values(array_filter($this->receiptWorkflowActions(), fn($a) => in_array($a->getName(), $keep, true)));

            return [...$workflow, ...$this->receiptNavigationActions()];
        }

        return [
            ...$this->receiptWorkflowActions(),
            ...$this->receiptNavigationActions(),
            Actions\EditAction::make(),
        ];
    }
}
