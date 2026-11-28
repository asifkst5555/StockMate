<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\SystemBackup;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class SystemBackupPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can perform any system backup operations.
     */
    public function before(User $user, $ability): ?bool
    {
        // Only active Super Admin users are allowed
        if ($user->hasRole(Role::SUPER_ADMIN) && $user->status == 1) {
            return true;
        }

        return false;
    }

    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, SystemBackup $systemBackup): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function download(User $user, SystemBackup $systemBackup): bool
    {
        return false;
    }

    public function verify(User $user, SystemBackup $systemBackup): bool
    {
        return false;
    }

    public function delete(User $user, SystemBackup $systemBackup): bool
    {
        return false;
    }
}
