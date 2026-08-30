<?php

namespace App\Services;

use App\Models\Address;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, User $actor): User
    {
        return DB::transaction(function () use ($data, $actor): User {
            $user = User::query()->create($this->attributes($data, $actor, creating: true));
            $this->syncAccess($user, $data);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        return DB::transaction(function () use ($user, $data, $actor): User {
            $user->fill($this->attributes($data, $actor, creating: false));
            $user->save();
            $this->syncAccess($user, $data);

            return $user;
        });
    }

    public function destroy(User $user, User $actor): void
    {
        $user->update(['updated_by' => $actor->id]);
        $user->tokens()->delete();
        $user->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $actor, bool $creating): array
    {
        $attributes = ['updated_by' => $actor->id];
        $fields = ['name', 'login', 'role', 'email', 'password', 'job_title', 'notes', 'light_mode', 'language', 'image_profile'];

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field];
            }
        }

        if ($creating || array_key_exists('address', $data)) {
            $attributes['address_id'] = array_key_exists('address', $data)
                ? $this->syncAddress($data['address'], $actor)
                : null;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function syncAddress(?array $payload, User $actor): ?int
    {
        if ($payload === null) {
            return null;
        }

        $values = $this->addressValues($payload, $actor);

        if (! isset($payload['id'])) {
            return Address::query()->create($values)->id;
        }

        $address = Address::query()->find($payload['id']);

        if (! $address) {
            throw ValidationException::withMessages([
                'address.id' => __('validation.exists', ['attribute' => 'address.id']),
            ]);
        }

        $address->update($values);

        return $address->id;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function addressValues(array $payload, User $actor): array
    {
        return [
            'type' => $payload['type'],
            'line_1' => $payload['line_1'],
            'line_2' => $payload['line_2'] ?? null,
            'neighborhood' => $payload['neighborhood'] ?? null,
            'city' => $payload['city'],
            'municipality' => $payload['municipality'] ?? null,
            'zip_code' => $payload['zip_code'],
            'country_id' => $payload['country_id'],
            'state_id' => $payload['state_id'],
            'updated_by' => $actor->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncAccess(User $user, array $data): void
    {
        if (array_key_exists('profile_ids', $data)) {
            $user->profiles()->sync($data['profile_ids']);
        }

        if (array_key_exists('permission_ids', $data)) {
            $user->permissions()->sync($data['permission_ids']);
        }
    }
}
