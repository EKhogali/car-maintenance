<?php

namespace App\Policies;

use App\Models\PaymentMethodAccount;
use App\Models\User;

/**
 * حسابات طرق الدفع الأربع ثابتة: لا إضافة ولا حذف.
 * يعرضها من يعرض الخزينة، ويعدّل رصيدها الافتتاحي المدير العام فقط (إلى أن تُحدَّد الصلاحيات النهائية).
 */
class PaymentMethodAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_treasury');
    }

    public function view(User $user, PaymentMethodAccount $account): bool
    {
        return $user->can('view_any_treasury');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, PaymentMethodAccount $account): bool
    {
        return $user->hasRole('super_admin');
    }

    public function delete(User $user, PaymentMethodAccount $account): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
