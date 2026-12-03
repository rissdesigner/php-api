<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UserService
{
    public function __construct(
        private AddressService $addresses,
        private EmailHtmlSanitizer $html,
        private EmailSignatureTemplate $signatures,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, User $actor): User
    {
        return DB::transaction(function () use ($data, $actor): User {
            $user = User::query()->create($this->attributes($data, $actor));
            $this->syncAccess($user, $data);
            $this->fillDefaultSignature($user);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        return DB::transaction(function () use ($user, $data, $actor): User {
            $emailChanged = array_key_exists('email', $data) && $data['email'] !== $user->email;
            $attributes = $this->attributes($data, $actor, $user);

            $user->fill($attributes);

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();
            $this->syncAccess($user, $data);

            return $user;
        });
    }

    public function storeImage(User $user, UploadedFile $file, User $actor): User
    {
        $path = sprintf(
            'users/%d/%s_image.%s',
            $user->id,
            now()->format('Y-m-d'),
            $file->guessExtension() ?: $file->extension()
        );

        $this->deleteStoredImage($user);
        Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));

        $user->update([
            'image_profile' => $path,
            'updated_by' => $actor->id,
        ]);

        return $user;
    }

    public function deleteImage(User $user, User $actor): User
    {
        $this->deleteStoredImage($user);

        $user->update([
            'image_profile' => null,
            'updated_by' => $actor->id,
        ]);

        return $user;
    }

    public function updatePassword(User $user, string $password, User $actor): User
    {
        $user->update([
            'password' => $password,
            'updated_by' => $actor->id,
        ]);

        return $user;
    }

    public function destroy(User $user, User $actor, string $reason): void
    {
        $this->deleteStoredImage($user);
        Storage::disk('public')->deleteDirectory('users/'.$user->id);

        $user->update(['updated_by' => $actor->id, 'deleted_reason' => $reason]);
        $user->tokens()->delete();
        $user->delete();
    }

    private function deleteStoredImage(User $user): void
    {
        if ($user->image_profile) {
            Storage::disk('public')->delete($user->image_profile);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $actor, ?User $user = null): array
    {
        $attributes = ['updated_by' => $actor->id];
        $fields = ['name', 'login', 'role', 'email', 'password', 'job_title', 'notes', 'light_mode', 'language', 'company_id'];

        if (array_key_exists('email_signature', $data)) {
            $raw = $data['email_signature'];
            $attributes['email_signature'] = $this->html->cleanOrNull($raw === null ? null : (string) $raw);
        }

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field];
            }
        }

        if ($user === null || array_key_exists('address', $data)) {
            $attributes['address_id'] = $this->addresses->sync($data['address'] ?? null, $user?->address_id, $actor);
        }

        return $attributes;
    }

    private function fillDefaultSignature(User $user): void
    {
        if ($user->email_signature !== null) {
            return;
        }

        $signature = $this->signatures->render($user);

        if ($signature === null) {
            return;
        }

        $user->update(['email_signature' => $signature]);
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
