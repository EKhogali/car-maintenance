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
        return [
            ...$this->receiptWorkflowActions(),
            ...$this->receiptNavigationActions(),
            Actions\EditAction::make(),
        ];
    }
}
