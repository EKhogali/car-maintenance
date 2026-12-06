<?php

namespace App\Filament\Resources\TreasuryResource\Pages;

use App\Filament\Resources\MaintenanceRecordResource;
use App\Filament\Resources\TreasuryResource;
use App\Models\MaintenanceRecord;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateTreasury extends CreateRecord
{
    protected static string $resource = TreasuryResource::class;

    /** أمر الصيانة الذي فُتحت منه الشاشة (إن وُجد) */
    /** يُحفظ عند فتح الشاشة (الطلبات اللاحقة لا تحمل الرابط الأصلي) */
    public ?int $fromOrder = null;

    protected function sourceOrderId(): ?int
    {
        $id = request()->query('maintenance_record_id');

        return filled($id) ? (int) $id : $this->fromOrder;
    }

    /** من داخل أمر الصيانة لا يظهر زر "إضافة وبدء المزيد" */
    protected function getFormActions(): array
    {
        return array_values(array_filter(parent::getFormActions(), fn($a) => ! ($this->fromOrder && $a->getName() === 'createAnother')));
    }

    public function mount(): void
    {
        // أمر الصيانة المقفل مجمَّد: لا تُضاف إليه إيصالات
        if (($id = $this->sourceOrderId()) && MaintenanceRecord::whereKey($id)->whereNotNull('closed_at')->exists()) {
            Notification::make()->title('أمر الصيانة مقفل: لا تُضاف إليه إيصالات. لسداد قيمة متأخرة سجّل إيصالا بلا أمر ليربطه المراجع.')->warning()->send();
            $this->redirect(MaintenanceRecordResource::getUrl('edit', ['record' => $id]));

            return;
        }

        $this->fromOrder = $this->sourceOrderId();

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        // رجوع مباشر إلى أمر الصيانة الذي جئت منه
        if (($id = $this->sourceOrderId()) && auth()->user()?->can('view_any_maintenance::record')) {
            return [
                Actions\Action::make('back_to_order')
                    ->label('العودة إلى أمر الصيانة #' . $id)
                    ->icon('heroicon-o-arrow-right')
                    ->color('primary')
                    ->url(MaintenanceRecordResource::getUrl('edit', ['record' => $id])),
            ];
        }

        return [];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // من لا يملك صلاحية تعديل التاريخ يُسجَّل إيصاله بتاريخ اليوم مهما أُرسل من النموذج
        if (!TreasuryResource::canChangeDate()) {
            $data['transaction_date'] = now()->toDateString();
        }

        return $data;
    }
}
