<?php

namespace App\Services;

use App\Models\Currency;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CurrencyService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Currency
    {
        return DB::transaction(fn (): Currency => Currency::query()->create($this->attributes($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Currency $currency, array $data): Currency
    {
        return DB::transaction(function () use ($currency, $data): Currency {
            $currency->fill($this->attributes($data));
            $currency->save();

            return $currency;
        });
    }

    public function destroy(Currency $currency): void
    {
        if ($this->inUse($currency)) {
            throw ValidationException::withMessages([
                'currency' => __('This currency cannot be deleted because it is in use.'),
            ]);
        }

        $currency->delete();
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
            'rate',
        ])->all();
    }

    private function inUse(Currency $currency): bool
    {
        foreach ([
            $currency->countries(),
            $currency->contacts(),
            $currency->products(),
            $currency->opportunities(),
            $currency->quotes(),
            $currency->invoices(),
            $currency->payments(),
        ] as $relation) {
            if ($this->relationHasRows($relation)) {
                return true;
            }
        }

        return false;
    }

    private function relationHasRows(HasMany $relation): bool
    {
        if (in_array(SoftDeletes::class, class_uses_recursive($relation->getRelated()), true)) {
            $relation->withTrashed();
        }

        return $relation->exists();
    }
}
