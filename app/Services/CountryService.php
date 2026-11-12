<?php

namespace App\Services;

use App\Models\Country;
use Illuminate\Support\Facades\DB;

class CountryService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Country
    {
        return DB::transaction(fn (): Country => Country::query()->create($this->attributes($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Country $country, array $data): Country
    {
        return DB::transaction(function () use ($country, $data): Country {
            $country->fill($this->attributes($data));
            $country->save();

            return $country;
        });
    }

    public function destroy(Country $country): void
    {
        $country->delete();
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
            'calling_code',
            'currency_id',
        ])->all();
    }
}
