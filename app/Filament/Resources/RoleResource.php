<?php

namespace App\Filament\Resources;

use BezhanSalleh\FilamentShield\Resources\RoleResource as ShieldRoleResource;
use Filament\Tables\Table;

/**
 * شاشة الأدوار من Shield كما هي، مع تعريب أسماء الأدوار النظامية في الجدول
 * (super_admin و panel_user أسماء ثابتة في النظام لا تُغيَّر في القاعدة).
 * وجود هذا الصنف يجعل Shield لا يسجل شاشته الأصلية، فلا تتكرر.
 */
class RoleResource extends ShieldRoleResource
{
    public const ROLE_LABELS = [
        'super_admin' => 'المدير العام',
        'panel_user' => 'مستخدم النظام',
    ];

    public static function roleLabel(?string $name): string
    {
        return self::ROLE_LABELS[$name] ?? str($name)->replace('_', ' ')->toString();
    }

    public static function getPages(): array
    {
        return [
            ...parent::getPages(),
            'index' => RoleResource\Pages\ListRoles::route('/'),
        ];
    }

    public static function table(Table $table): Table
    {
        $table = parent::table($table);
        $table->getColumn('name')?->formatStateUsing(fn($state): string => static::roleLabel($state));

        return $table;
    }
}
