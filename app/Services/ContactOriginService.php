<?php

namespace App\Services;

use App\Models\ContactOrigin;
use Illuminate\Support\Facades\DB;

class ContactOriginService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): ContactOrigin
    {
        return DB::transaction(fn (): ContactOrigin => ContactOrigin::query()->create($this->attributes($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ContactOrigin $contactOrigin, array $data): ContactOrigin
    {
        return DB::transaction(function () use ($contactOrigin, $data): ContactOrigin {
            $contactOrigin->fill($this->attributes($data));
            $contactOrigin->save();

            return $contactOrigin;
        });
    }

    public function destroy(ContactOrigin $contactOrigin): void
    {
        $contactOrigin->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return collect($data)->only([
            'code',
            'name',
            'name_spanish',
        ])->all();
    }
}
