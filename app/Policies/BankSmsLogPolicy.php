<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\BankSmsLog;
use Illuminate\Auth\Access\HandlesAuthorization;

class BankSmsLogPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:BankSmsLog');
    }

    public function view(AuthUser $authUser, BankSmsLog $bankSmsLog): bool
    {
        return $authUser->can('View:BankSmsLog');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:BankSmsLog');
    }

    public function update(AuthUser $authUser, BankSmsLog $bankSmsLog): bool
    {
        return $authUser->can('Update:BankSmsLog');
    }

    public function delete(AuthUser $authUser, BankSmsLog $bankSmsLog): bool
    {
        return $authUser->can('Delete:BankSmsLog');
    }

    public function restore(AuthUser $authUser, BankSmsLog $bankSmsLog): bool
    {
        return $authUser->can('Restore:BankSmsLog');
    }

    public function forceDelete(AuthUser $authUser, BankSmsLog $bankSmsLog): bool
    {
        return $authUser->can('ForceDelete:BankSmsLog');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:BankSmsLog');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:BankSmsLog');
    }

    public function replicate(AuthUser $authUser, BankSmsLog $bankSmsLog): bool
    {
        return $authUser->can('Replicate:BankSmsLog');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:BankSmsLog');
    }

}