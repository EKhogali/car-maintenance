<?php

namespace App\Policies;

use App\Models\User;
use App\Models\ReceiptType;
use Illuminate\Auth\Access\HandlesAuthorization;

class ReceiptTypePolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_receipt::type');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ReceiptType $receiptType): bool
    {
        return $user->can('view_receipt::type');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create_receipt::type');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ReceiptType $receiptType): bool
    {
        return $user->can('update_receipt::type');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ReceiptType $receiptType): bool
    {
        // منع حذف السجلات في كل النظام (الدفعة 6): لا يُحذف أي سجل حتى من المدير العام
        return false;
    }

    /**
     * Determine whether the user can bulk delete.
     */
    public function deleteAny(User $user): bool
    {
        // منع حذف السجلات في كل النظام (الدفعة 6): لا يُحذف أي سجل حتى من المدير العام
        return false;
    }

    /**
     * Determine whether the user can permanently delete.
     */
    public function forceDelete(User $user, ReceiptType $receiptType): bool
    {
        // منع حذف السجلات في كل النظام (الدفعة 6): لا يُحذف أي سجل حتى من المدير العام
        return false;
    }

    /**
     * Determine whether the user can permanently bulk delete.
     */
    public function forceDeleteAny(User $user): bool
    {
        // منع حذف السجلات في كل النظام (الدفعة 6): لا يُحذف أي سجل حتى من المدير العام
        return false;
    }

    /**
     * Determine whether the user can restore.
     */
    public function restore(User $user, ReceiptType $receiptType): bool
    {
        return $user->can('restore_receipt::type');
    }

    /**
     * Determine whether the user can bulk restore.
     */
    public function restoreAny(User $user): bool
    {
        return $user->can('restore_any_receipt::type');
    }

    /**
     * Determine whether the user can replicate.
     */
    public function replicate(User $user, ReceiptType $receiptType): bool
    {
        return $user->can('replicate_receipt::type');
    }

    /**
     * Determine whether the user can reorder.
     */
    public function reorder(User $user): bool
    {
        return $user->can('reorder_receipt::type');
    }
}
