<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProfileService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Profile
    {
        return DB::transaction(function () use ($data): Profile {
            $profile = Profile::query()->create($this->attributes($data));
            $this->syncPermissions($profile, $data);

            return $profile;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Profile $profile, array $data): Profile
    {
        return DB::transaction(function () use ($profile, $data): Profile {
            if ($profile->isAdmin()) {
                unset($data['slug']);
            }

            $profile->fill($this->attributes($data));
            $profile->save();
            $this->syncPermissions($profile, $data);

            return $profile;
        });
    }

    public function destroy(Profile $profile): void
    {
        if ($profile->isAdmin()) {
            throw ValidationException::withMessages([
                'profile' => __('The Admin profile cannot be deleted.'),
            ]);
        }

        $profile->delete();
    }

    /**
     * @param  list<int>  $userIds
     */
    public function attachUsers(Profile $profile, array $userIds): Profile
    {
        $alreadyAssigned = $profile->users()->whereIn('users.id', $userIds)->exists();

        if ($alreadyAssigned) {
            throw ValidationException::withMessages([
                'user_ids' => __('This user is already assigned to the profile.'),
            ]);
        }

        $profile->users()->attach($userIds);

        return $profile;
    }

    public function detachUser(Profile $profile, User $user): Profile
    {
        if (! $profile->users()->where('users.id', $user->id)->exists()) {
            abort(404);
        }

        $profile->users()->detach($user);

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return collect($data)->only(['slug', 'name', 'description'])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncPermissions(Profile $profile, array $data): void
    {
        if (array_key_exists('permission_ids', $data)) {
            $profile->permissions()->sync($data['permission_ids']);
        }
    }
}
