<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CarMakeResource\Pages;
use App\Models\CarMake;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** الشركات المصنعة للسيارات: قائمة أساسية تغذي حقل "الشركة المصنعة" في بيانات السيارة */
class CarMakeResource extends Resource
{
    protected static ?string $model = CarMake::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $recordTitleAttribute = 'name';

    public static function fields(): array
    {
        return [
            Forms\Components\TextInput::make('name')->label('اسم الشركة (بالعربية)')->required()->maxLength(255)->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('name_en')->label('الاسم بالإنجليزية')->maxLength(255),
            Forms\Components\Toggle::make('is_active')->label('ظاهرة في القائمة')->default(true)
                ->helperText('لا تُحذف الشركات؛ أوقف ظهورها هنا إن لم تعد مطلوبة. السيارات المسجلة بها لا تتأثر.'),
        ];
    }

    /**
     * حقل "الشركة المصنعة" في بيانات السيارة: قائمة منسدلة قابلة للبحث تقرأ من جدول الشركات،
     * ومنها يمكن إضافة شركة جديدة (لمن يملك صلاحية إضافة الشركات).
     */
    public static function select(): Forms\Components\Select
    {
        return Forms\Components\Select::make('make')
            ->label(__('car.make'))
            ->options(fn() => CarMake::options())
            ->getOptionLabelUsing(fn($value) => CarMake::options()[$value] ?? $value)
            ->searchable()
            ->required()
            ->createOptionForm(static::fields())
            ->createOptionUsing(fn(array $data) => CarMake::create($data)->name)
            ->createOptionAction(fn(Forms\Components\Actions\Action $action) => $action
                ->modalHeading('إضافة شركة مصنعة')
                ->visible(fn() => (bool) auth()->user()?->can('create', CarMake::class)));
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields())->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('الشركة')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name_en')->label('بالإنجليزية')->searchable()->placeholder('-'),
                Tables\Columns\IconColumn::make('is_active')->label('ظاهرة')->boolean(),
            ])
            ->actions([Tables\Actions\EditAction::make()])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCarMakes::route('/'),
            'create' => Pages\CreateCarMake::route('/create'),
            'edit' => Pages\EditCarMake::route('/{record}/edit'),
        ];
    }

    public static function getNavigationGroup(): string
    {
        return __('Master Data');
    }

    public static function getNavigationLabel(): string
    {
        return 'الشركات المصنعة';
    }

    public static function getModelLabel(): string
    {
        return 'شركة مصنعة';
    }

    public static function getPluralModelLabel(): string
    {
        return 'الشركات المصنعة';
    }
}
