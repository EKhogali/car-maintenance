<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Resources\MaintenanceRecordResource;
use App\Models\MaintenanceRecord;
use App\Models\Treasury;
use App\Support\Fmt;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** قائمة أوامر الصيانة الخاصة بالزبون داخل صفحته (للعرض؛ الضغط على الأمر يفتحه) */
class MaintenanceRecordsRelationManager extends RelationManager
{
    protected static string $relationship = 'maintenanceRecords';

    protected static ?string $title = 'أوامر الصيانة';

    protected static ?string $modelLabel = 'أمر صيانة';

    protected static ?string $pluralModelLabel = 'أوامر الصيانة';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view_any_maintenance::record');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn($query) => $query->with('car')->withSum(
                ['receipts as income_total' => fn($q) => $q->where('type', 'income')->where('status', '!=', Treasury::STATUS_CANCELLED)],
                'amount'
            ))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('رقم الأمر')->sortable(),
                Tables\Columns\TextColumn::make('service_date')->label('التاريخ')->date()->sortable(),
                Tables\Columns\TextColumn::make('car.license_plate')->label('السيارة')
                    ->formatStateUsing(fn($state, MaintenanceRecord $r) => trim(($r->car?->make ?? '') . ' ' . ($r->car?->model ?? '')) . ' — ' . $state),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn($state) => MaintenanceRecord::statusLabels()[$state] ?? $state)
                    ->color(fn($state) => $state === MaintenanceRecord::STATUS_COMPLETED ? 'success' : 'warning'),
                Tables\Columns\TextColumn::make('due')->label('قيمة العمل')
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل'),
                Tables\Columns\TextColumn::make('income_total')->label('المدفوع')
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')
                    ->default(0),
                Tables\Columns\TextColumn::make('remaining')->label('المتبقي')
                    ->state(fn(MaintenanceRecord $r) => $r->isLegacy() ? 0 : round((float) $r->due - (float) $r->income_total, 3))
                    ->formatStateUsing(fn($state, MaintenanceRecord $r) => $r->isLegacy() ? 'مسدد (قديم)' : Fmt::money($state) . ' د.ل')
                    ->color(fn($state) => $state > 0 ? 'danger' : 'success'),
                Tables\Columns\IconColumn::make('settled')->label('خالص')->boolean()
                    ->state(fn(MaintenanceRecord $r) => $r->isLegacy() || round((float) $r->due - (float) $r->income_total, 3) <= 0),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('الحالة')->options(MaintenanceRecord::statusLabels()),
            ])
            ->recordUrl(fn(MaintenanceRecord $r) => MaintenanceRecordResource::getUrl('edit', ['record' => $r]))
            ->headerActions([])
            ->actions([])
            ->bulkActions([])
            ->emptyStateHeading('لا توجد أوامر صيانة لهذا الزبون');
    }
}
