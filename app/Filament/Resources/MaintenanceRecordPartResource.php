<?php
namespace App\Filament\Resources;

use App\Filament\Resources\MaintenanceRecordPartResource\Pages;
use App\Models\MaintenanceRecordPart;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Models\MaintenanceRecord;
use App\Models\Part;

class MaintenanceRecordPartResource extends Resource
{
    protected static ?string $model = MaintenanceRecordPart::class;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    public static function form(Form $form): Form
    {
        return $form->schema([

            Forms\Components\Select::make('maintenance_record_id')
                ->label('طلب الصيانة')
                ->relationship('maintenanceRecord', 'id')
                ->searchable()
                ->preload()
                ->required(),

            ...static::partUsageFields(),

        ])->columns(1);
    }

    /**
     * حقول سطر قطعة الغيار، مشتركة بين هذه الصفحة وتبويب القطع داخل أمر الصيانة.
     * السعر للزبون = سعر التكلفة + قيمة الزيادة، وإن لم توجد زيادة فهو يساوي التكلفة.
     */
    public static function partUsageFields(): array
    {
        $recalc = function (callable $get, callable $set) {
            $cost = (float) ($get('cost_price') ?: 0);
            $markup = (float) ($get('markup') ?: 0);
            $set('unit_price', round($cost + $markup, 3));
        };

        return [
            Forms\Components\Select::make('part_id')
                ->label('القطعة')
                ->relationship('part', 'name')
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function ($state, callable $get, callable $set) use ($recalc) {
                    if (blank($get('cost_price')) && filled($state)) {
                        $set('cost_price', Part::find($state)?->price);
                        $recalc($get, $set);
                    }
                })
                // إضافة قطعة جديدة على الطاير دون مغادرة الشاشة
                ->createOptionForm([
                    Forms\Components\TextInput::make('name')->label('اسم القطعة')->required(),
                    Forms\Components\TextInput::make('code')->label('رمز القطعة'),
                    Forms\Components\TextInput::make('price')->label('سعر التكلفة')->numeric()->required(),
                ])
                ->createOptionModalHeading('إضافة قطعة غيار جديدة')
                ->required(),

            // المورد الذي اشتُريت منه القطعة؛ يمكن اختيار مورد موجود أو إضافة مورد جديد على الطاير
            Forms\Components\Select::make('supplier_id')
                ->label('المورد')
                ->relationship('supplier', 'name')
                ->searchable()
                ->preload()
                ->createOptionForm(\App\Filament\Resources\SupplierResource::fields())
                ->createOptionModalHeading('إضافة مورد جديد'),

            Forms\Components\TextInput::make('quantity')
                ->label('الكمية')
                ->numeric()
                ->default(1)
                ->minValue(1)
                ->live(onBlur: true)
                ->required(),

            Forms\Components\TextInput::make('cost_price')
                ->label('سعر التكلفة (فاتورة الشراء) - داخلي')
                ->helperText('لا يظهر للزبون ولا في المطبوعات')
                ->numeric()
                ->minValue(0)
                ->prefix('د.ل')
                ->required()
                ->live(onBlur: true)
                ->afterStateUpdated(fn(callable $get, callable $set) => $recalc($get, $set)),

            Forms\Components\TextInput::make('markup')
                ->label('قيمة الزيادة للوحدة (أتعاب الشراء)')
                ->numeric()
                ->minValue(0)
                ->default(0)
                ->prefix('د.ل')
                ->live(onBlur: true)
                ->afterStateUpdated(fn(callable $get, callable $set) => $recalc($get, $set)),

            Forms\Components\TextInput::make('unit_price')
                ->label('السعر للزبون (للوحدة)')
                ->helperText('يُحسب تلقائيا = التكلفة + الزيادة')
                ->numeric()
                ->prefix('د.ل')
                ->disabled()
                ->dehydrated(),

            Forms\Components\Placeholder::make('line_total_preview')
                ->label('إجمالي السطر للزبون (الكمية × السعر)')
                ->content(fn(callable $get) => \App\Support\Fmt::money((float) ($get('quantity') ?: 0) * (float) ($get('unit_price') ?: 0)) . ' د.ل'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('maintenanceRecord.id')
                    ->label('طلب الصيانة')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('part.name')
                    ->label('القطعة')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('quantity')
                    ->label('الكمية'),

                Tables\Columns\TextColumn::make('cost_price')
                    ->label('سعر التكلفة')
                    ->formatStateUsing(fn ($state) => number_format($state, 3) . ' د.ل')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('markup')
                    ->label('الزيادة')
                    ->formatStateUsing(fn ($state) => number_format($state, 3) . ' د.ل')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('unit_price')
                    ->label('السعر للزبون')
                    ->formatStateUsing(fn ($state) => number_format($state, 3) . ' د.ل'),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ])
            ->defaultSort('maintenance_record_id', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMaintenanceRecordParts::route('/'),
            'create' => Pages\CreateMaintenanceRecordPart::route('/create'),
            'edit' => Pages\EditMaintenanceRecordPart::route('/{record}/edit'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return 'قطع الغيار المستخدمة';
    }

    public static function getNavigationGroup(): string
    {
        return __('Transactional Data');
    }

    public static function getModelLabel(): string
    {
        return 'استخدام قطعة';
    }

    public static function getPluralModelLabel(): string
    {
        return 'قطع مستخدمة';
    }
}
