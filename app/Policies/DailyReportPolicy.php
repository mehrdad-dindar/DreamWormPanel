<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\DailyReport;
use Illuminate\Auth\Access\HandlesAuthorization;

class DailyReportPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:DailyReport');
    }

    public function view(AuthUser $authUser, DailyReport $dailyReport): bool
    {
        return $authUser->can('View:DailyReport');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:DailyReport');
    }

    public function update(AuthUser $authUser, DailyReport $dailyReport): bool
    {
        return $authUser->can('Update:DailyReport');
    }

    public function delete(AuthUser $authUser, DailyReport $dailyReport): bool
    {
        return $authUser->can('Delete:DailyReport');
    }

    public function restore(AuthUser $authUser, DailyReport $dailyReport): bool
    {
        return $authUser->can('Restore:DailyReport');
    }

    public function forceDelete(AuthUser $authUser, DailyReport $dailyReport): bool
    {
        return $authUser->can('ForceDelete:DailyReport');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:DailyReport');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:DailyReport');
    }

    public function replicate(AuthUser $authUser, DailyReport $dailyReport): bool
    {
        return $authUser->can('Replicate:DailyReport');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:DailyReport');
    }

}