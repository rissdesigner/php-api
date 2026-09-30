<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermissionService
{
    /**
     * @param  list<int>  $permissionIds
     * @param  list<int>  $userIds
     * @param  list<int>  $profileIds
     */
    public function assign(array $permissionIds, array $userIds, array $profileIds, string $mode): void
    {
        $profiles = Profile::query()->whereIn('id', $profileIds)->get();

        if ($profiles->contains(fn (Profile $profile): bool => $profile->isAdmin())) {
            throw ValidationException::withMessages([
                'profile_ids' => __('Permissions cannot be assigned to the Admin profile.'),
            ]);
        }

        $users = User::query()->whereIn('id', $userIds)->get();

        DB::transaction(function () use ($permissionIds, $users, $profiles, $mode): void {
            foreach ($users as $user) {
                $this->syncDirectPermissions($user, $permissionIds, $mode);
            }

            foreach ($profiles as $profile) {
                $this->syncDirectPermissions($profile, $permissionIds, $mode);
            }
        });
    }

    public function attachUser(Permission $permission, User $user): Permission
    {
        if ($permission->users()->where('users.id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'user_id' => __('This permission is already assigned to the user.'),
            ]);
        }

        $permission->users()->attach($user);

        return $permission;
    }

    public function detachUser(Permission $permission, User $user): Permission
    {
        $permission->users()->detach($user);

        return $permission;
    }

    public function attachProfile(Permission $permission, Profile $profile): Permission
    {
        if ($profile->isAdmin()) {
            throw ValidationException::withMessages([
                'profile_id' => __('Permissions cannot be assigned to the Admin profile.'),
            ]);
        }

        if ($permission->profiles()->where('profiles.id', $profile->id)->exists()) {
            throw ValidationException::withMessages([
                'profile_id' => __('This permission is already assigned to the profile.'),
            ]);
        }

        $permission->profiles()->attach($profile);

        return $permission;
    }

    public function detachProfile(Permission $permission, Profile $profile): Permission
    {
        if ($profile->isAdmin()) {
            throw ValidationException::withMessages([
                'profile' => __('Permissions cannot be removed from the Admin profile.'),
            ]);
        }

        $permission->profiles()->detach($profile);

        return $permission;
    }

    /**
     * @param  list<int>  $permissionIds
     */
    private function syncDirectPermissions(User|Profile $model, array $permissionIds, string $mode): void
    {
        if ($mode === 'replace') {
            $model->permissions()->sync($permissionIds);

            return;
        }

        $model->permissions()->syncWithoutDetaching($permissionIds);
    }
}
