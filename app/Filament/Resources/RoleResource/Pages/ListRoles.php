<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use BezhanSalleh\FilamentShield\Resources\RoleResource\Pages\ListRoles as ShieldListRoles;

/** قائمة الأدوار من Shield لكن بجدول RoleResource المعرّب */
class ListRoles extends ShieldListRoles
{
    protected static string $resource = RoleResource::class;
}
