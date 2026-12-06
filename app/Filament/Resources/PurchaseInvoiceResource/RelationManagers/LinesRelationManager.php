<?php

namespace App\Filament\Resources\PurchaseInvoiceResource\RelationManagers;

use App\Filament\Resources\MaintenanceRecordResource;
use App\Filament\Resources\TreasuryResource;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceRecordPart;
use App\Models\Part;
use App\Models\PurchaseInvoiceLine;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** بنود فاتورة المشتريات: إضافة وتعديل، وإدراج البند في أمر صيانة مفتوح، وإزالة البند غير المدرج وغير المدفوع. */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'بنود الفاتورة';

    protected static ?string $modelLabel = 'بند';

    protected static ?string $pluralModelLabel = 'البنود';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('part_id')
                ->label('القطعة')
                ->relationship('part', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->createOptionForm([
                    Forms\Components\TextInput::make('name')->label('اسم القطعة')->required()->maxLength(255),
                    Forms\Components\TextInput::make('price')->label('السعر')->numeric()->default(0)->required(),
                ])
                ->createOptionUsing(fn(array $data) => Part::create($data + ['quantity' => 0])->getKey())
                ->createOptionModalHeading('إضافة قطعة جديدة'),
            Forms\Components\TextInput::make('quantity')->label('الكمية')->numeric()->minValue(0.01)->default(1)->required(),
            Forms\Components\TextInput::make('cost_price')->label('سعر التكلفة للوحدة')->numeric()->minValue(0)->prefix('د.ل')->required(),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        $money = fn($state) => Fmt::money($state) . ' د.ل';

        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn($query) => $query->with(['part', 'orderPart.maintenanceRecord', 'orderPart.supplierReceipt', 'supplierReceipt']))
            ->columns([
                Tables\Columns\TextColumn::make('part.name')->label('القطعة'),
                Tables\Columns\TextColumn::make('quantity')->label('الكمية'),
                Tables\Columns\TextColumn::make('cost_price')->label('سعر التكلفة')->formatStateUsing($money),
                Tables\Columns\TextColumn::make('total')->label('الإجمالي')->state(fn($record) => $record->total())->formatStateUsing($money),
                Tables\Columns\TextColumn::make('order')->label('أمر الصيانة')
                    ->state(fn(PurchaseInvoiceLine $r) => $r->isAssigned() ? '#' . $r->orderPart->maintenance_record_id : null)
                    ->placeholder('غير مدرج')
                    ->url(fn(PurchaseInvoiceLine $r) => $r->isAssigned() ? MaintenanceRecordResource::getUrl('edit', ['record' => $r->orderPart->maintenance_record_id]) : null),
                Tables\Columns\IconColumn::make('paid')->label('مدفوع للمورد')->boolean()->state(fn(PurchaseInvoiceLine $r) => $r->isPaid()),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('إضافة بند')
                    ->visible(fn() => auth()->user()?->can('update_purchase::invoice')),
            ])
            ->actions([
                // إدراج البند في أمر صيانة مفتوح: يُنشأ سطر قطعة في الأمر بنفس المورد والتكلفة
                Tables\Actions\Action::make('assign')
                    ->label('إدراج في أمر صيانة')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->color('primary')
                    ->visible(fn(PurchaseInvoiceLine $r) => ! $r->isAssigned() && auth()->user()?->can('update_purchase::invoice'))
                    ->modalHeading('إدراج البند في أمر صيانة')
                    ->modalDescription('يُضاف البند كسطر قطعة في أمر الصيانة (بمورده وسعر تكلفته)، فيدخل في إجمالي الأمر. الأوامر المقفلة لا تقبل إضافة.')
                    ->form([
                        Forms\Components\Select::make('order_id')
                            ->label('أمر الصيانة (المفتوحة فقط)')
                            ->searchable()
                            ->required()
                            ->getSearchResultsUsing(function (string $search) {
                                $like = "%{$search}%";

                                return MaintenanceRecord::query()->with('car.customer')->whereNull('closed_at')
                                    ->where(function (Builder $q) use ($search, $like) {
                                        if (ctype_digit(ltrim($search, '#'))) {
                                            $q->orWhere('id', (int) ltrim($search, '#'));
                                        }
                                        $q->orWhereHas('car', fn($c) => $c->where('license_plate', 'like', $like)->orWhere('make', 'like', $like))
                                            ->orWhereHas('car.customer', fn($c) => $c->where('name', 'like', $like));
                                    })
                                    ->latest('id')->limit(30)->get()
                                    ->mapWithKeys(fn($r) => [$r->id => TreasuryResource::maintenanceRecordLabel($r)])->all();
                            })
                            ->getOptionLabelUsing(fn($v) => TreasuryResource::maintenanceRecordLabel(MaintenanceRecord::with('car.customer')->find($v))),
                        Forms\Components\TextInput::make('markup')
                            ->label('القيمة التي تضيفها الشركة على الوحدة (للزبون)')
                            ->numeric()->minValue(0)->default(0)->prefix('د.ل'),
                    ])
                    ->action(function (PurchaseInvoiceLine $record, array $data) {
                        $order = MaintenanceRecord::findOrFail($data['order_id']);
                        if ($order->isClosed()) {
                            Notification::make()->title('أمر الصيانة مقفل')->danger()->send();

                            return;
                        }
                        DB::transaction(function () use ($record, $order, $data) {
                            $line = PurchaseInvoiceLine::lockForUpdate()->findOrFail($record->id);
                            if ($line->isAssigned()) {
                                return;
                            }
                            $part = MaintenanceRecordPart::create([
                                'maintenance_record_id' => $order->id,
                                'part_id' => $line->part_id,
                                'supplier_id' => $line->invoice->supplier_id,
                                'quantity' => $line->quantity,
                                'cost_price' => $line->cost_price,
                                'markup' => $data['markup'] ?? 0,
                                'unit_price' => (float) $line->cost_price + (float) ($data['markup'] ?? 0),
                                'purchase_invoice_line_id' => $line->id,
                                // البند المدفوع قبل إدراجه يبقى مدفوعا في الأمر
                                'supplier_receipt_id' => $line->supplier_receipt_id,
                            ]);
                            $line->forceFill(['maintenance_record_part_id' => $part->id])->save();
                        });
                        Notification::make()->title('أُدرج البند في أمر الصيانة #' . $order->id)->success()->send();
                    }),

                Tables\Actions\EditAction::make(),

                // إزالة بند خاطئ: فقط إن لم يُدرج في أمر ولم يُدفع ثمنه
                Tables\Actions\Action::make('remove')
                    ->label('إزالة')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('يُزال البند من الفاتورة ويُسجَّل ذلك باسمك.')
                    ->visible(fn(PurchaseInvoiceLine $r) => ! $r->isAssigned() && ! $r->isPaid() && auth()->user()?->can('update_purchase::invoice'))
                    ->action(function (PurchaseInvoiceLine $record) {
                        \Illuminate\Support\Facades\Log::info('purchase invoice line removed', ['line' => $record->id, 'invoice' => $record->purchase_invoice_id, 'user' => auth()->id(), 'data' => $record->toArray()]);
                        $record->delete();
                        Notification::make()->title('أُزيل البند')->success()->send();
                    }),
            ])
            ->emptyStateHeading('لا توجد بنود في هذه الفاتورة بعد');
    }
}
