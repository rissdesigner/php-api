<?php

namespace App\Services;

use App\Models\Address;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class AddressService
{
    /**
     * Creates or updates the single address of a record and returns its id, or null when the payload is null.
     * The addresses table is shared by users, contacts and companies, so a payload id is only accepted when it
     * is the record's current address.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public function sync(?array $payload, ?int $currentId, User $actor): ?int
    {
        if ($payload === null) {
            return null;
        }

        $values = $this->values($payload, $actor);

        if (! isset($payload['id'])) {
            return Address::query()->create($values)->id;
        }

        $address = (int) $payload['id'] === $currentId ? Address::query()->find($currentId) : null;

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
    private function values(array $payload, User $actor): array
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
}
