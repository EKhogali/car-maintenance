<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ExpenseReceiptResource;
use App\Filament\Resources\IncomeReceiptResource;
use App\Models\Account;
use App\Models\MaintenanceRecord;
use App\Models\ReceiptType;
use App\Models\Setting;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * شاشة المراجع المالي: كل إيصالات "الحساب الوسيط" (مثلا قبض من زبون بلا أمر صيانة) مع إمكانية
 * ربط الإيصال بأمر صيانة محدد وتغيير حسابه (توجيه مالي). التعديل للمسودة فقط؛ المؤكد يُلغى تأكيده أولا.
 */
class ReceiptReview extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $view = 'filament.pages.receipt-review';

    protected static ?string $navigationIcon = 'heroicon-o-link';

    protected static ?string $title = 'التسويات والتوجيه المحاسبي';

    public static function getNavigationGroup(): ?string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return 'التسويات والتوجيه المحاسبي';
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('page_ReceiptReview');
    }

    public function getSubheading(): ?string
    {
        $account = Account::find(Setting::intermediateAccountId());

        return $account
            ? 'إيصالات الحساب الوسيط «' . $account->name . '»: اربطها بأمر صيانة أو وجّهها إلى حساب مناسب.'
            : 'لم يُحدَّد الحساب الوسيط بعد: اختره من الإعدادات العامة.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn(): Builder => Treasury::query()
                ->with(['account', 'customer', 'maintenanceRecord.car.customer', 'supplier'])
                ->where('account_id', Setting::intermediateAccountId() ?: 0)
                ->where('status', '!=', Treasury::STATUS_CANCELLED))
            ->columns([
                Tables\Columns\TextColumn::make('serial_no')->label('الرقم التسلسلي')->placeholder('مسودة')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('id')->label('مرجع داخلي')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn($state) => Treasury::statusLabels()[$state] ?? $state)
                    ->color(fn($state) => $state === Treasury::STATUS_CONFIRMED ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('type')->label('النوع')
                    ->formatStateUsing(fn($state) => $state === 'income' ? 'قبض' : 'صرف'),
                Tables\Columns\TextColumn::make('transaction_date')->label('التاريخ')->date(Fmt::DATE)->sortable(),
                Tables\Columns\TextColumn::make('party')->label('الزبون / الجهة')
                    ->state(fn(Treasury $r) => $r->customerName() ?? $r->supplier?->name ?? '-'),
                Tables\Columns\TextColumn::make('amount')->label('القيمة')->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')->sortable(),
                Tables\Columns\TextColumn::make('purpose')->label('وذلك عن')->limit(40)->placeholder('-'),
                Tables\Columns\TextColumn::make('maintenance_record_id')->label('أمر الصيانة')->placeholder('غير مرتبط')
                    ->formatStateUsing(fn($state) => $state ? '#' . $state : null),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('linked')->label('الارتباط بأمر')
                    ->trueLabel('المرتبطة')->falseLabel('غير المرتبطة')
                    ->queries(
                        true: fn(Builder $q) => $q->whereNotNull('maintenance_record_id'),
                        false: fn(Builder $q) => $q->whereNull('maintenance_record_id'),
                        blank: fn(Builder $q) => $q,
                    ),
                Tables\Filters\SelectFilter::make('status')->label('الحالة')->options(Treasury::statusLabels()),
            ])
            ->actions([
                // ربط بأمر صيانة (مفتوح فقط) وتوجيه الحساب، للمسودة
                Tables\Actions\Action::make('link')
                    ->label('ربط بأمر صيانة')
                    ->icon('heroicon-o-link')
                    ->color('primary')
                    ->visible(fn(Treasury $r) => $r->type === 'income' && $r->status === Treasury::STATUS_DRAFT && ! $r->maintenance_record_id)
                    ->modalHeading('ربط الإيصال بأمر صيانة')
                    ->modalDescription('يُربط الإيصال بأمر صيانة مفتوح، ويُوجَّه إلى حساب إيرادات الخدمات (أو الحساب الذي تختاره). بعد الربط راجع الإيصال ثم أكّده.')
                    ->fillForm(fn() => ['account_id' => Setting::serviceRevenueAccountId()])
                    ->form([
                        Forms\Components\Select::make('maintenance_record_id')
                            ->label('أمر الصيانة (المفتوحة فقط)')
                            ->searchable()
                            ->required()
                            ->getSearchResultsUsing(fn(string $search) => $this->openOrders($search))
                            ->getOptionLabelUsing(fn($value) => \App\Filament\Resources\TreasuryResource::maintenanceRecordLabel(MaintenanceRecord::with('car.customer')->find($value))),
                        Forms\Components\Select::make('account_id')
                            ->label('الحساب')
                            ->options(fn() => Account::query()->forReceipt('income')->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (Treasury $record, array $data) {
                        abort_unless(Gate::allows('update', $record), 403);
                        $record->forceFill([
                            'maintenance_record_id' => $data['maintenance_record_id'],
                            'account_id' => $data['account_id'],
                            'receipt_type_id' => ReceiptType::SERVICE_REVENUE_ID,
                        ])->save();
                        Notification::make()->title('رُبط الإيصال بأمر الصيانة #' . $data['maintenance_record_id'])->success()->send();
                    }),

                // توجيه مالي: تغيير الحساب فقط
                Tables\Actions\Action::make('change_account')
                    ->label('تغيير الحساب')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('gray')
                    ->visible(fn(Treasury $r) => $r->status === Treasury::STATUS_DRAFT)
                    ->modalHeading('تغيير حساب الإيصال')
                    ->fillForm(fn(Treasury $r) => ['account_id' => $r->account_id])
                    ->form(fn(Treasury $r) => [
                        Forms\Components\Select::make('account_id')
                            ->label('الحساب')
                            ->options(fn() => Account::query()->forReceipt($r->type)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (Treasury $record, array $data) {
                        abort_unless(Gate::allows('update', $record), 403);
                        $record->forceFill(['account_id' => $data['account_id']])->save();
                        Notification::make()->title('تغيّر حساب الإيصال')->success()->send();
                    }),

                // المؤكد لا يُعدَّل: يلغى تأكيده أولا
                Tables\Actions\Action::make('unconfirm')
                    ->label('إلغاء التأكيد')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('يعود الإيصال مسودة (بنفس رقمه) ليمكن ربطه أو تغيير حسابه، ثم تؤكده من جديد.')
                    ->visible(fn(Treasury $r) => Gate::allows('unconfirm', $r))
                    ->action(function (Treasury $record) {
                        $record->unconfirm();
                        Notification::make()->title('عاد الإيصال مسودة')->success()->send();
                    }),

                Tables\Actions\Action::make('confirm')
                    ->label('تأكيد')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn(Treasury $r) => Gate::allows('confirm', $r))
                    ->action(function (Treasury $record) {
                        $record->confirm();
                        Notification::make()->title('تم تأكيد الإيصال (الرقم التسلسلي ' . $record->serial_no . ')')->success()->send();
                    }),

                Tables\Actions\Action::make('open')
                    ->label('فتح')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn(Treasury $r) => ($r->type === 'income' ? IncomeReceiptResource::class : ExpenseReceiptResource::class)::getUrl('view', ['record' => $r->id])),
            ])
            ->actionsPosition(Tables\Enums\ActionsPosition::BeforeColumns)
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('لا توجد إيصالات على الحساب الوسيط');
    }

    /** أوامر مفتوحة تطابق البحث (رقم الأمر، اللوحة، اسم الزبون) */
    protected function openOrders(string $search): array
    {
        $like = "%{$search}%";

        return MaintenanceRecord::query()
            ->with('car.customer')
            ->whereNull('closed_at')
            ->where(function (Builder $q) use ($search, $like) {
                if (ctype_digit(ltrim($search, '#'))) {
                    $q->orWhere('id', (int) ltrim($search, '#'));
                }
                $q->orWhereHas('car', fn($c) => $c->where('license_plate', 'like', $like)->orWhere('make', 'like', $like))
                    ->orWhereHas('car.customer', fn($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->latest('id')->limit(30)->get()
            ->mapWithKeys(fn($r) => [$r->id => \App\Filament\Resources\TreasuryResource::maintenanceRecordLabel($r)])
            ->all();
    }
}
