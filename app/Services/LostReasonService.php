<?php

namespace App\Services;

use App\Models\LostReason;
use Illuminate\Support\Facades\DB;

class LostReasonService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): LostReason
    {
        return DB::transaction(fn (): LostReason => LostReason::query()->create($this->attributes($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(LostReason $lostReason, array $data): LostReason
    {
        return DB::transaction(function () use ($lostReason, $data): LostReason {
            $lostReason->fill($this->attributes($data));
            $lostReason->save();

            return $lostReason;
        });
    }

    public function destroy(LostReason $lostReason): void
    {
        $lostReason->delete();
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
        ])->all();
    }
}
