<?php

namespace App\Services;

use App\Models\Tax;
use Illuminate\Support\Facades\DB;

class TaxService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Tax
    {
        return DB::transaction(fn (): Tax => Tax::query()->create($this->attributes($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Tax $tax, array $data): Tax
    {
        return DB::transaction(function () use ($tax, $data): Tax {
            $tax->fill($this->attributes($data));
            $tax->save();

            return $tax;
        });
    }

    public function destroy(Tax $tax): void
    {
        $tax->delete();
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
            'name_spanish',
            'description',
            'type',
            'rate',
            'country_id',
        ])->all();
    }
}
