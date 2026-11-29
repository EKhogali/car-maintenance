<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AccountResource\Pages;
use App\Filament\Resources\AccountResource\RelationManagers;
use App\Models\Account;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class AccountResource extends Resource
{
    protected static ?string $model = Account::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    /**
     * حقول الحساب، مشتركة مع "إضافة حساب" من داخل الإيصال.
     * $receiptType: عند الإضافة من إيصال قبض يكون النوع "إيراد" إجباريا، ومن إيصال صرف لا يُقبل "إيراد".
     */
    public static function fields(?string $receiptType = null): array
    {
        $types = Account::typeLabels();
        if ($receiptType === 'income') {
            $types = [Account::TYPE_REVENUE => $types[Account::TYPE_REVENUE]];
        } elseif ($receiptType === 'expense') {
            unset($types[Account::TYPE_REVENUE]);
        }

        return [
            Forms\Components\TextInput::make('name')
                ->label('اسم الحساب')
                ->required()
                ->maxLength(255),
            Forms\Components\Select::make('type')
                ->label('نوع الحساب')
                ->options($types)
                ->default(match ($receiptType) {
                    'income' => Account::TYPE_REVENUE,
                    'expense' => Account::TYPE_EXPENSE,
                    default => null,
                })
                ->required()
                ->helperText('إيصالات القبض لا تقبل إلا حسابات الإيراد.'),
            Forms\Components\TextInput::make('opening_balance')
                ->label('الرصيد الافتتاحي')
                ->numeric()
                ->step(0.001)
                ->default(0)
                ->prefix('د.ل')
                ->required(),
            Forms\Components\DatePicker::make('opening_date')
                ->label('تاريخ الرصيد الافتتاحي')
                ->helperText('يبدأ كشف حركة الحساب من هذا التاريخ بالرصيد الافتتاحي؛ الإيصالات قبله لا تُحسب.')
                ->required(fn(callable $get) => (float) $get('opening_balance') != 0),
            Forms\Components\Textarea::make('description')
                ->label('الوصف')
                ->columnSpanFull(),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم الحساب')
                    ->searchable(),
                Tables\Columns\TextColumn::make('type')
                    ->label('نوع الحساب')
                    ->badge()
                    ->formatStateUsing(fn($state) => Account::typeLabels()[$state] ?? $state)
                    ->color(fn($state) => match ($state) {
                        Account::TYPE_REVENUE => 'success',
                        Account::TYPE_EXPENSE => 'danger',
                        default => 'gray',
                    })
                    ->placeholder('غير محدد')
                    ->sortable(),
                Tables\Columns\TextColumn::make('opening_balance')
                    ->label('الرصيد الافتتاحي')
                    ->formatStateUsing(fn($state) => \App\Support\Fmt::money($state))
                    ->sortable(),
                Tables\Columns\TextColumn::make('opening_date')
                    ->label('تاريخ الرصيد الافتتاحي')
                    ->date(\App\Support\Fmt::DATE)
                    ->placeholder('-')
                    ->sortable(),
                Tables\Columns\TextColumn::make('current_balance')
                    ->label('الرصيد الحالي')
                    ->state(fn(Account $record) => $record->currentBalance())
                    ->formatStateUsing(fn($state) => \App\Support\Fmt::money($state))
                    ->url(fn(Account $record) => \App\Filament\Pages\AccountStatement::getUrl(['account' => $record->id])),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label('نوع الحساب')
                    ->options(Account::typeLabels()),
            ])
            ->actions([
                Tables\Actions\Action::make('statement')
                    ->label('كشف الحساب')
                    ->icon('heroicon-o-book-open')
                    ->color('gray')
                    ->url(fn(Account $record) => \App\Filament\Pages\AccountStatement::getUrl(['account' => $record->id])),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAccounts::route('/'),
            'create' => Pages\CreateAccount::route('/create'),
            'edit' => Pages\EditAccount::route('/{record}/edit'),
        ];
    }

    public static function getNavigationGroup(): string
{
    return __('Treasury Management');
}

public static function getNavigationLabel(): string
{
    return __('account.navigation_label');
}

public static function getModelLabel(): string
{
    return __('account.model_label');
}

public static function getPluralModelLabel(): string
{
    return __('account.plural_label');
}

}
