<?php

namespace App\Services;

use App\Models\ContactBusiness;
use Illuminate\Support\Facades\DB;

class ContactBusinessService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): ContactBusiness
    {
        return DB::transaction(fn (): ContactBusiness => ContactBusiness::query()->create($this->attributes($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ContactBusiness $contactBusiness, array $data): ContactBusiness
    {
        return DB::transaction(function () use ($contactBusiness, $data): ContactBusiness {
            $contactBusiness->fill($this->attributes($data));
            $contactBusiness->save();

            return $contactBusiness;
        });
    }

    public function destroy(ContactBusiness $contactBusiness): void
    {
        $contactBusiness->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return collect($data)->only([
            'slug',
            'name',
            'country_id',
            'type',
        ])->all();
    }
}
