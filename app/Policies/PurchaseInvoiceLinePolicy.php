<?php

namespace App\Policies;

use App\Models\PurchaseInvoiceLine;
use App\Models\User;

/** بنود الفاتورة تتبع صلاحيات الفاتورة نفسها؛ الحذف يتم بإجراء مخصص (للبند غير المدرج وغير المدفوع فقط). */
class PurchaseInvoiceLinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_purchase::invoice');
    }

    public function view(User $user, PurchaseInvoiceLine $line): bool
    {
        return $user->can('view_purchase::invoice');
    }

    public function create(User $user): bool
    {
        return $user->can('update_purchase::invoice');
    }

    public function update(User $user, PurchaseInvoiceLine $line): bool
    {
        return $user->can('update_purchase::invoice') && ! $line->isAssigned() && ! $line->isPaid();
    }

    public function delete(User $user, PurchaseInvoiceLine $line): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
