<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Customer;
use App\Models\Treasury;
use App\Models\User;
use App\Support\ActivityLogger;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** سجل النشاط: كل حركات المستخدمين مع الفلترة حسب المستخدم والحدث والفترة والزبون وأمر الصيانة والسيارة والإيصال. */
class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn($query) => $query->with(['customer', 'car', 'maintenanceRecord', 'treasury']))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('الوقت')
                    ->formatStateUsing(fn($state) => $state?->format('Y/m/d H:i:s'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('user_name')->label('المستخدم')->placeholder('-')->searchable(),
                Tables\Columns\TextColumn::make('event')->label('الحدث')->badge()
                    ->formatStateUsing(fn($state) => ActivityLog::eventLabels()[$state] ?? $state)
                    ->color(fn($state) => match ($state) {
                        'create' => 'success', 'update' => 'info', 'confirm' => 'success', 'cancel', 'login_failed', 'delete' => 'danger',
                        'unconfirm' => 'warning', 'report', 'export', 'print' => 'primary', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('description')->label('التفاصيل')->wrap()->searchable()
                    ->extraAttributes(['style' => 'min-width: 22rem; white-space: normal;']),
                Tables\Columns\TextColumn::make('explanation')->label('شرح العملية')
                    ->state(fn(ActivityLog $record) => ActivityLogger::explain($record->event, $record->properties))
                    ->placeholder('-')->wrap()->limit(300)
                    ->extraAttributes(['style' => 'min-width: 22rem; white-space: normal;']),
                Tables\Columns\TextColumn::make('customer.name')->label('الزبون')->placeholder('-')
                    ->url(fn(ActivityLog $r) => $r->customer_id ? CustomerResource::getUrl('edit', ['record' => $r->customer_id]) : null)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('maintenance_record_id')->label('أمر الصيانة')->placeholder('-')
                    ->formatStateUsing(fn($state) => $state ? '#' . $state : null)
                    ->url(fn(ActivityLog $r) => $r->maintenance_record_id ? MaintenanceRecordResource::getUrl('edit', ['record' => $r->maintenance_record_id]) : null)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('car.license_plate')->label('السيارة (اللوحة)')->placeholder('-')->toggleable(),
                Tables\Columns\TextColumn::make('treasury')->label('الإيصال')->placeholder('-')
                    ->state(fn(ActivityLog $r) => $r->treasury ? ($r->treasury->display_no) : ($r->treasury_id ? '#' . $r->treasury_id : null))
                    ->toggleable(),
                Tables\Columns\TextColumn::make('ip')->label('عنوان IP')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('url')->label('الرابط')->limit(60)->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('properties')->label('التفاصيل التقنية')->limit(80)
                    ->formatStateUsing(fn($state) => $state ? json_encode($state, JSON_UNESCAPED_UNICODE) : null)->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('user_id')->label('المستخدم')
                    ->options(fn() => User::orderBy('name')->pluck('name', 'id')->all())->searchable(),
                Tables\Filters\SelectFilter::make('event')->label('نوع الحدث')->multiple()->options(ActivityLog::eventLabels()),
                Tables\Filters\Filter::make('period')->label('الفترة')
                    ->form([
                        Forms\Components\DateTimePicker::make('from')->label('من (التاريخ والوقت)')->seconds(false),
                        Forms\Components\DateTimePicker::make('to')->label('إلى (التاريخ والوقت)')->seconds(false),
                    ])
                    ->columns(2)
                    ->query(fn(Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn($qq, $v) => $qq->where('created_at', '>=', $v))
                        ->when($data['to'] ?? null, fn($qq, $v) => $qq->where('created_at', '<=', $v)))
                    ->indicateUsing(fn(array $data) => ($data['from'] ?? null) || ($data['to'] ?? null)
                        ? 'الفترة: ' . ($data['from'] ?? '...') . ' → ' . ($data['to'] ?? '...') : null),
                Tables\Filters\Filter::make('customer')->label('الزبون')
                    ->form([
                        Forms\Components\Select::make('customer_id')->label('الزبون')->searchable()
                            ->getSearchResultsUsing(fn(string $search) => Customer::where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->limit(30)->pluck('name', 'id')->all())
                            ->getOptionLabelUsing(fn($value) => Customer::find($value)?->name),
                    ])
                    ->query(fn(Builder $query, array $data) => $query->when($data['customer_id'] ?? null, fn($qq, $v) => $qq->where('customer_id', $v)))
                    ->indicateUsing(fn(array $data) => ($data['customer_id'] ?? null) ? 'الزبون: ' . Customer::find($data['customer_id'])?->name : null),
                Tables\Filters\Filter::make('order')->label('أمر الصيانة')
                    ->form([Forms\Components\TextInput::make('order_id')->label('رقم أمر الصيانة')->numeric()])
                    ->query(fn(Builder $query, array $data) => $query->when($data['order_id'] ?? null, fn($qq, $v) => $qq->where('maintenance_record_id', $v)))
                    ->indicateUsing(fn(array $data) => ($data['order_id'] ?? null) ? 'أمر الصيانة #' . $data['order_id'] : null),
                Tables\Filters\Filter::make('car')->label('السيارة')
                    ->form([
                        Forms\Components\Select::make('car_id')->label('السيارة (اللوحة أو الماركة)')->searchable()
                            ->getSearchResultsUsing(fn(string $search) => Car::where('license_plate', 'like', "%{$search}%")->orWhere('make', 'like', "%{$search}%")->limit(30)->get()
                                ->mapWithKeys(fn($c) => [$c->id => trim($c->make . ' ' . $c->model) . ' — ' . $c->license_plate])->all())
                            ->getOptionLabelUsing(fn($value) => ($c = Car::find($value)) ? trim($c->make . ' ' . $c->model) . ' — ' . $c->license_plate : null),
                    ])
                    ->query(fn(Builder $query, array $data) => $query->when($data['car_id'] ?? null, fn($qq, $v) => $qq->where('car_id', $v)))
                    ->indicateUsing(fn(array $data) => ($data['car_id'] ?? null) ? 'السيارة: ' . Car::find($data['car_id'])?->license_plate : null),
                Tables\Filters\Filter::make('receipt')->label('الإيصال')
                    ->form([Forms\Components\TextInput::make('no')->label('رقم الإيصال (التسلسلي أو المرجع الداخلي)')->numeric()])
                    ->query(fn(Builder $query, array $data) => $query->when($data['no'] ?? null, fn($qq, $v) => $qq->whereNotNull('treasury_id')->where(
                        fn($w) => $w->where('treasury_id', $v)->orWhereIn('treasury_id', Treasury::where('serial_no', $v)->select('id'))
                    )))
                    ->indicateUsing(fn(array $data) => ($data['no'] ?? null) ? 'الإيصال ' . $data['no'] : null),
            ], layout: Tables\Enums\FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make()->label('حذف المحدد')
                    ->after(fn() => ActivityLogger::log('delete', 'حذف سجلات محددة من سجل النشاط')),
            ])
            ->defaultSort('id', 'desc')
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListActivityLogs::route('/')];
    }

    public static function getNavigationLabel(): string
    {
        return 'سجل النشاط';
    }

    public static function getModelLabel(): string
    {
        return 'سجل';
    }

    public static function getPluralModelLabel(): string
    {
        return 'سجل النشاط';
    }
}
