<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Treasury;
use Illuminate\Auth\Access\HandlesAuthorization;

class TreasuryPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_treasury');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Treasury $treasury): bool
    {
        return $user->can('view_treasury');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create_treasury');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Treasury $treasury): bool
    {
        return $user->can('update_treasury') && $treasury->isEditable();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Treasury $treasury): bool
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
    public function forceDelete(User $user, Treasury $treasury): bool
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
    public function restore(User $user, Treasury $treasury): bool
    {
        return $user->can('restore_treasury');
    }

    /**
     * Determine whether the user can bulk restore.
     */
    public function restoreAny(User $user): bool
    {
        return $user->can('restore_any_treasury');
    }

    /**
     * Determine whether the user can replicate.
     */
    public function replicate(User $user, Treasury $treasury): bool
    {
        return $user->can('replicate_treasury');
    }

    /**
     * Determine whether the user can reorder.
     */
    public function reorder(User $user): bool
    {
        return $user->can('reorder_treasury');
    }

    /** تأكيد إيصال مسودة */
    public function confirm(User $user, Treasury $treasury): bool
    {
        return $user->can('confirm_treasury')
            && $treasury->status === Treasury::STATUS_DRAFT
            && ! $treasury->orderIsClosed();
    }

    /** إلغاء إيصال: بصلاحية مستقلة، ولا يلغي المستخدم إيصالا أنشأه بنفسه */
    public function cancel(User $user, Treasury $treasury): bool
    {
        return $user->can('cancel_treasury')
            && ! $treasury->isCancelled()
            && ! $treasury->orderIsClosed()
            && (int) $treasury->created_by !== (int) $user->id;
    }

    /** إلغاء التأكيد: يعود الإيصال المؤكد مسودة ليُعدَّل (المراجع)، ما لم يكن أمره مقفلا */
    public function unconfirm(User $user, Treasury $treasury): bool
    {
        return $user->can('unconfirm_treasury')
            && $treasury->status === Treasury::STATUS_CONFIRMED
            && ! $treasury->orderIsClosed();
    }
}
