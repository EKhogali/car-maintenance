<?php

namespace App\Filament\Resources\TreasuryResource\Pages\Concerns;

use App\Filament\Actions\TrackedPageHtml2MediaAction;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\Treasury;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;

/** أزرار رأس صفحة الإيصال: تأكيد، طباعة، إلغاء، والانتقال إلى أمر الصيانة والزبون */
trait HasReceiptNavigation
{
    protected function receiptWorkflowActions(): array
    {
        return [
            Actions\Action::make('confirm')
                ->label('تأكيد الإيصال')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('تأكيد الإيصال')
                ->modalDescription('بعد التأكيد لا يمكن تعديل الإيصال أو حذفه، ويصبح جاهزا للطباعة.')
                ->visible(fn() => Gate::allows('confirm', $this->getRecord()))
                ->action(function () {
                    $this->getRecord()->confirm();
                    Notification::make()->title('تم تأكيد الإيصال، ويمكنك طباعته الآن')->success()->send();
                    $this->redirect(static::getResource()::getUrl('view', ['record' => $this->getRecord()]));
                }),

            TrackedPageHtml2MediaAction::make('print_receipt')
                ->label('طباعة الإيصال')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->preview()
                ->visible(fn() => $this->getRecord()->canPrint())
                ->onPrint(fn() => $this->getRecord()->markPrinted())
                ->content(fn() => view('treasury-receipt', [
                    'receipt' => $this->getRecord()->loadMissing(['account', 'receiptType', 'supplier', 'mechanic', 'maintenanceRecord.car.customer']),
                    'copies' => 1,
                ])),

            TrackedPageHtml2MediaAction::make('print_receipt_2')
                ->label('طباعة نسختين')
                ->icon('heroicon-o-document-duplicate')
                ->color('gray')
                ->preview()
                ->visible(fn() => $this->getRecord()->canPrint())
                ->onPrint(fn() => $this->getRecord()->markPrinted())
                ->content(fn() => view('treasury-receipt', [
                    'receipt' => $this->getRecord()->loadMissing(['account', 'receiptType', 'supplier', 'mechanic', 'maintenanceRecord.car.customer']),
                    'copies' => 2,
                ])),

            // المسودة: نفس الزر، ويعرض "تأكيد وطباعة" أو رسالة توضح من يستطيع التأكيد
            static::getResource()::configureDraftPrintAction(Actions\Action::make('print_draft')),

            // إلغاء التأكيد (للمراجع): يعود الإيصال مسودة بنفس رقمه ليُعدَّل حسابه ثم يُؤكَّد من جديد
            Actions\Action::make('unconfirm')
                ->label('إلغاء التأكيد')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->outlined()
                ->requiresConfirmation()
                ->modalHeading('إلغاء تأكيد الإيصال')
                ->modalDescription('يعود الإيصال مسودة (ويحتفظ برقمه التسلسلي) فيمكن تعديل حسابه وبياناته ثم تأكيده من جديد. لا يدخل التقارير الافتراضية وهو مسودة.')
                ->visible(fn() => Gate::allows('unconfirm', $this->getRecord()))
                ->action(function () {
                    $this->getRecord()->unconfirm();
                    Notification::make()->title('عاد الإيصال مسودة، يمكنك تعديله الآن')->success()->send();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),

            Actions\Action::make('cancel')
                ->label('إلغاء الإيصال')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->outlined()
                ->modalHeading('إلغاء الإيصال')
                ->modalDescription('يبقى الإيصال في النظام بحالة "ملغي" ولا يدخل في التقارير. لا يمكن التراجع.')
                ->form([
                    Forms\Components\TextInput::make('cancel_reason')->label('سبب الإلغاء')->required()->maxLength(255),
                ])
                ->visible(fn() => Gate::allows('cancel', $this->getRecord()))
                ->action(function (array $data) {
                    $this->getRecord()->cancel($data['cancel_reason']);
                    Notification::make()->title('تم إلغاء الإيصال')->success()->send();
                    $this->redirect(static::getResource()::getUrl('view', ['record' => $this->getRecord()]));
                }),
        ];
    }

    protected function receiptNavigationActions(): array
    {
        $order = $this->getRecord()->maintenanceRecord;
        $customer = $order?->car?->customer;

        $share = array_map(
            fn($a) => $a->visible(fn() => $this->getRecord()->canPrint() && auth()->user()?->can('view_any_treasury')),
            \App\Filament\Actions\ShareDocumentActions::make(fn() => \App\Filament\Actions\ShareDocumentActions::receiptInfo($this->getRecord()->loadMissing(['customer', 'supplier', 'mechanic', 'maintenanceRecord.car.customer']))),
        );

        return [
            ...$share,
            Actions\Action::make('go_order')
                ->label($order ? 'العودة إلى أمر الصيانة #' . $order->id : 'أمر الصيانة')
                ->icon('heroicon-o-arrow-right')
                ->color('primary')
                ->visible(fn() => $order && auth()->user()?->can('view_any_maintenance::record'))
                ->url(fn() => MaintenanceRecordResource::getUrl('edit', ['record' => $order])),

            Actions\Action::make('go_customer')
                ->label($customer ? 'الزبون: ' . $customer->name : 'الزبون')
                ->icon('heroicon-o-user')
                ->color('gray')
                ->outlined()
                ->visible(fn() => $customer && auth()->user()?->can('view_any_customer'))
                ->url(fn() => CustomerResource::getUrl('edit', ['record' => $customer])),
        ];
    }
}
