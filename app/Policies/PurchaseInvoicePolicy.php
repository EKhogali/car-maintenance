<?php

namespace App\Policies;

use App\Models\PurchaseInvoice;
use App\Models\User;

class PurchaseInvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_purchase::invoice');
    }

    public function view(User $user, PurchaseInvoice $invoice): bool
    {
        return $user->can('view_purchase::invoice');
    }

    public function create(User $user): bool
    {
        return $user->can('create_purchase::invoice');
    }

    public function update(User $user, PurchaseInvoice $invoice): bool
    {
        return $user->can('update_purchase::invoice');
    }

    // منع الحذف في كل النظام
    public function delete(User $user, PurchaseInvoice $invoice): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, PurchaseInvoice $invoice): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, PurchaseInvoice $invoice): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, PurchaseInvoice $invoice): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
