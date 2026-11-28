<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\BreederTray;
use Illuminate\Auth\Access\HandlesAuthorization;

class BreederTrayPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:BreederTray');
    }

    public function view(AuthUser $authUser, BreederTray $breederTray): bool
    {
        return $authUser->can('View:BreederTray');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:BreederTray');
    }

    public function update(AuthUser $authUser, BreederTray $breederTray): bool
    {
        return $authUser->can('Update:BreederTray');
    }

    public function delete(AuthUser $authUser, BreederTray $breederTray): bool
    {
        return $authUser->can('Delete:BreederTray');
    }

    public function restore(AuthUser $authUser, BreederTray $breederTray): bool
    {
        return $authUser->can('Restore:BreederTray');
    }

    public function forceDelete(AuthUser $authUser, BreederTray $breederTray): bool
    {
        return $authUser->can('ForceDelete:BreederTray');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:BreederTray');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:BreederTray');
    }

    public function replicate(AuthUser $authUser, BreederTray $breederTray): bool
    {
        return $authUser->can('Replicate:BreederTray');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:BreederTray');
    }

}