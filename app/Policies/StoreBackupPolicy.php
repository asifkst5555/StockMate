<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\Store;
use App\Models\StoreBackup;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Auth\Access\HandlesAuthorization;

class StoreBackupPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::SUPER_ADMIN) || $user->hasRole(Role::ADMIN);
    }

    public function view(User $user, StoreBackup $backup): bool
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        return $backup->tenant_id === $user->tenant_id;
    }

    public function create(User $user, Store $store): bool
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        if ((int) $store->user_id === (int) $user->id) {
            return true;
        }

        return UserStore::where('user_id', $user->id)
            ->where('store_id', $store->id)
            ->exists() && $user->hasRole(Role::ADMIN);
    }

    public function download(User $user, StoreBackup $backup): bool
    {
        return $this->view($user, $backup);
    }

    public function restore(User $user, Store $store): bool
    {
        return $this->create($user, $store);
    }

    public function delete(User $user, StoreBackup $backup): bool
    {
        return $this->view($user, $backup);
    }
}
