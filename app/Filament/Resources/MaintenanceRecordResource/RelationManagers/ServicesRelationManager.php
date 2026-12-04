<?php

namespace App\Filament\Resources\MaintenanceRecordResource\RelationManagers;

use App\Models\ServiceCategory;
use App\Models\ServiceType;
use App\Support\Fmt;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * خدمات أمر الصيانة في جدول كلاسيكي؛ الإضافة والتعديل من نافذة منبثقة.
 * الإجماليات تُعاد حسابها تلقائيا عبر MaintenanceRecordServiceObserver وتظهر في البطاقات أعلى الصفحة.
 */
class ServicesRelationManager extends RelationManager
{
    protected static string $relationship = 'services';

    protected static ?string $title = 'الخدمات';

    protected static ?string $modelLabel = 'خدمة';

    protected static ?string $pluralModelLabel = 'الخدمات';

    // الأمر المقفل: الجدول للعرض فقط
    public function isReadOnly(): bool
    {
        return (bool) $this->getOwnerRecord()->isClosed();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('service_type_id')
                ->label('الخدمة')
                // مفاتيح الخيارات = رقم الخدمة الحقيقي (لا flatMap لأنه يعيد ترقيم المفاتيح)
                ->options(fn() => ServiceType::with('category')->orderBy('name')->get()
                    ->mapWithKeys(fn($t) => [$t->id => trim(($t->category?->name ? $t->category->name . ' - ' : '') . $t->name)])
                    ->all())
                ->searchable()
                ->required()
                ->live()
                // السعر الافتراضي للخدمة يُملأ عند اختيارها (يمكن تعديله)
                ->afterStateUpdated(function ($state, callable $set) {
                    if (filled($state) && ($price = ServiceType::whereKey($state)->value('price')) > 0) {
                        $set('price', $price);
                    }
                }),

            Forms\Components\TextInput::make('price')
                ->label('السعر')
                ->numeric()
                ->minValue(0)
                ->prefix('د.ل')
                ->required(),
        ])->columns(1);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                Tables\Columns\TextColumn::make('serviceType.name')
                    ->label('الخدمة')
                    ->formatStateUsing(fn($state, $record) => trim(($record->serviceType?->category?->name ? $record->serviceType->category->name . ' - ' : '') . $state)),
                Tables\Columns\TextColumn::make('price')
                    ->label('السعر')
                    ->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي الخدمات')->formatStateUsing(fn($state) => Fmt::money($state) . ' د.ل')),
            ])
            ->modifyQueryUsing(fn($query) => $query->with('serviceType.category'))
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('إضافة خدمة')
                    ->modalHeading('إضافة خدمة')
                    ->after(fn($livewire) => $livewire->dispatch('refreshOrderStats')),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->after(fn($livewire) => $livewire->dispatch('refreshOrderStats')),
                Tables\Actions\DeleteAction::make()
                    ->label('إلغاء الخدمة')
                    ->modalHeading('إلغاء الخدمة من أمر الصيانة')
                    ->modalDescription('ستُزال الخدمة من هذا الأمر ويُعاد حساب الإجمالي. هل أنت متأكد؟')
                    ->after(fn($livewire) => $livewire->dispatch('refreshOrderStats')),
            ])
            ->emptyStateHeading('لا توجد خدمات في هذا الأمر');
    }
}
