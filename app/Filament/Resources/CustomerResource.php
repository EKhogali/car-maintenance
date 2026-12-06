<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Resources\CustomerResource\RelationManagers;
use App\Models\Customer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use App\Filament\Resources\CustomerResource\RelationManagers\CarRelationManager;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    // البحث العام في أعلى الشاشة: بالاسم أو الهاتف
    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'phone'];
    }

    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return array_filter(['الهاتف' => $record->phone]);
    }

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {
        $isCompany = fn(callable $get) => $get('customer_type') === Customer::TYPE_COMPANY;

        return $form->schema([
            Forms\Components\Select::make('customer_type')
                ->label('نوع الزبون')
                ->options(Customer::typeLabels())
                ->default(Customer::TYPE_INDIVIDUAL)
                ->selectablePlaceholder(false)
                ->required()
                ->live(),

            Forms\Components\TextInput::make('name')
                ->label(fn(callable $get) => $get('customer_type') === Customer::TYPE_COMPANY ? 'اسم الشركة' : __('customer.name'))
                ->required()
                ->maxLength(100),

            Forms\Components\TextInput::make('representative_name')->label('اسم المندوب')->visible($isCompany)->maxLength(100),
            Forms\Components\TextInput::make('representative_phone')->label('هاتف المندوب')->visible($isCompany)->maxLength(50),
            Forms\Components\TextInput::make('company_activity')->label('نشاط الشركة')->visible($isCompany)->maxLength(150),
            Forms\Components\Select::make('legal_form')->label('النوع القانوني للشركة')->visible($isCompany)
                ->options(Customer::legalForms())->searchable(),

            Forms\Components\TextInput::make('email')
                ->label(__('customer.email'))
                ->email()
                ->maxLength(100),

            Forms\Components\TextInput::make('phone')
                ->label(fn(callable $get) => $get('customer_type') === Customer::TYPE_COMPANY ? 'هاتف الشركة' : __('customer.phone'))
                ->required()
                ->maxLength(20),

            Forms\Components\TextInput::make('city')
                ->label(__('customer.city'))
                ->required(),

            Forms\Components\TextInput::make('address')
                ->label(fn(callable $get) => $get('customer_type') === Customer::TYPE_COMPANY ? 'عنوان الشركة' : __('customer.address')),

            Forms\Components\TextInput::make('national_id')
                ->label(__('customer.national_id'))
                ->visible(fn(callable $get) => $get('customer_type') !== Customer::TYPE_COMPANY),

            Forms\Components\Textarea::make('notes')
                ->label(__('customer.notes'))
                ->rows(3)
                ->visible(fn(callable $get) => $get('customer_type') !== Customer::TYPE_COMPANY),

            // ملاحظات الشركة بتنسيق: عناوين غليظة، نقاط، تسطير...
            Forms\Components\RichEditor::make('company_notes')
                ->label('ملاحظات عن الشركة')
                ->visible($isCompany)
                ->toolbarButtons(['bold', 'italic', 'underline', 'strike', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'link', 'undo', 'redo'])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
{
    return $table
        ->columns([
            Tables\Columns\TextColumn::make('name')
                ->label(__('customer.name'))
                ->searchable()
                ->sortable(),

            Tables\Columns\TextColumn::make('customer_type')
                ->label('النوع')
                ->badge()
                ->formatStateUsing(fn($state) => Customer::typeLabels()[$state] ?? $state)
                ->color(fn($state) => $state === Customer::TYPE_COMPANY ? 'info' : 'gray'),

            Tables\Columns\TextColumn::make('phone')
                ->label(__('customer.phone')),

            Tables\Columns\TextColumn::make('city')
                ->label(__('customer.city')),

            // الضغط على المتبقي يفتح أوامر صيانة هذا الزبون
            Tables\Columns\TextColumn::make('remaining')
                ->label('المتبقي على الزبون')
                ->state(fn(Customer $record) => $record->remainingTotal())
                ->formatStateUsing(fn($state) => number_format((float) $state, 3) . ' د.ل')
                ->color(fn($state) => $state > 0 ? 'danger' : 'success')
                ->weight('bold')
                ->url(fn(Customer $record) => MaintenanceRecordResource::getUrl('index', [
                    'tableFilters' => ['customer' => ['customer_id' => $record->id]],
                ])),

            Tables\Columns\TextColumn::make('created_at')
                ->label(__('customer.created_at'))
                ->since(),
        ])
        ->filters([
            Tables\Filters\SelectFilter::make('customer_type')->label('النوع')->options(Customer::typeLabels()),
            Tables\Filters\SelectFilter::make('city')
                ->label(__('customer.filter.city'))
                ->options(
                    Customer::query()->pluck('city', 'city')->unique()->toArray()
                ),
        ])
        ->actions([
            Tables\Actions\ViewAction::make(),
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make(),
        ])
        ->bulkActions([
            Tables\Actions\DeleteBulkAction::make(),
        ])
        ->defaultSort('created_at', 'desc');
}

    public static function getRelations(): array
    {
        return [
        CarRelationManager::class,
        RelationManagers\MaintenanceRecordsRelationManager::class,
    ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
    
    public static function getNavigationLabel(): string
    {
        return __('customer.navigation_label');
    }

    public static function getNavigationGroup(): string
    {
        return __('Master Data');
    }

    public static function getModelLabel(): string
    {
        return __('customer.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customer.plural_label');
    }
}
