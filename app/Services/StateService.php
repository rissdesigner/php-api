<?php

namespace App\Services;

use App\Models\State;
use Illuminate\Support\Facades\DB;

class StateService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): State
    {
        return DB::transaction(fn (): State => State::query()->create($this->attributes($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(State $state, array $data): State
    {
        return DB::transaction(function () use ($state, $data): State {
            $state->fill($this->attributes($data));
            $state->save();

            return $state;
        });
    }

    public function destroy(State $state): void
    {
        $state->delete();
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
        ])->all();
    }
}
