<?php

namespace App\Policies;

use App\Models\ActivityLog;
use App\Models\User;

/** سجل النشاط: عرض بصلاحية، وحذف بصلاحية خاصة (للمدير العام) عندما يكبر الجدول. لا إضافة ولا تعديل. */
class ActivityLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_activity::log');
    }

    public function view(User $user, ActivityLog $log): bool
    {
        return $user->can('view_activity::log');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ActivityLog $log): bool
    {
        return false;
    }

    public function delete(User $user, ActivityLog $log): bool
    {
        return $user->can('delete_activity::log');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_activity::log');
    }

    public function forceDelete(User $user, ActivityLog $log): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
