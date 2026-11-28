<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\WorkShift;
use Illuminate\Auth\Access\HandlesAuthorization;

class WorkShiftPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:WorkShift');
    }

    public function view(AuthUser $authUser, WorkShift $workShift): bool
    {
        return $authUser->can('View:WorkShift');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:WorkShift');
    }

    public function update(AuthUser $authUser, WorkShift $workShift): bool
    {
        return $authUser->can('Update:WorkShift');
    }

    public function delete(AuthUser $authUser, WorkShift $workShift): bool
    {
        return $authUser->can('Delete:WorkShift');
    }

    public function restore(AuthUser $authUser, WorkShift $workShift): bool
    {
        return $authUser->can('Restore:WorkShift');
    }

    public function forceDelete(AuthUser $authUser, WorkShift $workShift): bool
    {
        return $authUser->can('ForceDelete:WorkShift');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:WorkShift');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:WorkShift');
    }

    public function replicate(AuthUser $authUser, WorkShift $workShift): bool
    {
        return $authUser->can('Replicate:WorkShift');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:WorkShift');
    }

}