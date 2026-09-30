<?php

namespace App\Services;

use App\Models\Status;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StatusService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Status
    {
        return DB::transaction(fn (): Status => Status::query()->create($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Status $status, array $data): Status
    {
        return DB::transaction(function () use ($status, $data): Status {
            $status->fill($data);
            $status->save();

            return $status;
        });
    }

    public function destroy(Status $status): void
    {
        if ($status->contacts()->exists()) {
            throw ValidationException::withMessages([
                'status' => __('This status cannot be deleted because it is in use.'),
            ]);
        }

        DB::transaction(fn () => $status->delete());
    }
}
