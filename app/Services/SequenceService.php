<?php

namespace App\Services;

use App\Enums\SequenceType;
use App\Models\Sequence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SequenceService
{
    public function generateFolio(string $type): string
    {
        $sequenceType = SequenceType::from($type);
        $year = (int) now()->format('Y');

        $number = DB::transaction(function () use ($sequenceType, $year): int {
            $sequence = Sequence::query()
                ->where('type', $sequenceType->value)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                try {
                    Sequence::query()->create([
                        'type' => $sequenceType->value,
                        'year' => $year,
                        'last_number' => 0,
                    ]);
                } catch (QueryException) {
                    // Another request created the row first.
                }

                $sequence = Sequence::query()
                    ->where('type', $sequenceType->value)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $sequence->increment('last_number');

            return $sequence->last_number;
        });

        return sprintf('%s-%d-%06d', $sequenceType->prefix(), $year, $number);
    }
}
