<?php

namespace App\Filament\Resources;

use App\Filament\Pages\PaymentMethodLedger;
use App\Filament\Resources\PaymentMethodAccountResource\Pages;
use App\Models\PaymentMethodAccount;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** الحسابات التحليلية لطرق الدفع الأربع: الرصيد الافتتاحي وتاريخه، والرصيد الحالي، وكشف الحساب */
class PaymentMethodAccountResource extends Resource
{
    protected static ?string $model = PaymentMethodAccount::class;

    protected static ?string $navigationIcon = 'heroicon-o-wallet';

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'payment-method-accounts';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->label('اسم الحساب')->disabled(),
            Forms\Components\TextInput::make('opening_balance')->label('الرصيد الافتتاحي')->numeric()->prefix('د.ل')->required(),
            Forms\Components\DatePicker::make('opening_date')->label('تاريخ الرصيد الافتتاحي')
                ->helperText('تُحسب حركات الحساب من هذا التاريخ فما بعده. اتركه فارغا لحساب كل الحركات.'),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('الحساب')->weight('bold'),
                Tables\Columns\TextColumn::make('opening_balance')->label('الرصيد الافتتاحي')
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل'),
                Tables\Columns\TextColumn::make('opening_date')->label('تاريخ الرصيد الافتتاحي')->date()->placeholder('-'),
                // الضغط على الرصيد يفتح كشف الحساب (الأستاذ المساعد)
                Tables\Columns\TextColumn::make('balance')->label('الرصيد الحالي')
                    ->state(fn(PaymentMethodAccount $record) => $record->currentBalance())
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')
                    ->weight('bold')
                    ->url(fn(PaymentMethodAccount $record) => PaymentMethodLedger::getUrl(['method' => $record->method])),
            ])
            ->actions([
                Tables\Actions\Action::make('ledger')
                    ->label('كشف الحساب')
                    ->icon('heroicon-o-book-open')
                    ->url(fn(PaymentMethodAccount $record) => PaymentMethodLedger::getUrl(['method' => $record->method])),
                Tables\Actions\EditAction::make()->label('الرصيد الافتتاحي'),
            ])
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPaymentMethodAccounts::route('/'),
            'edit' => Pages\EditPaymentMethodAccount::route('/{record}/edit'),
        ];
    }

    public static function getNavigationGroup(): string
    {
        return __('Treasury Management');
    }

    public static function getNavigationLabel(): string
    {
        return 'الأرصدة الافتتاحية لطرق الدفع';
    }

    public static function getModelLabel(): string
    {
        return 'حساب طريقة دفع';
    }

    public static function getPluralModelLabel(): string
    {
        return 'حسابات طرق الدفع';
    }
}
