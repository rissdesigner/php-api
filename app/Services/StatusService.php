<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\Quote;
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
        if ($this->inUse($status)) {
            throw ValidationException::withMessages([
                'status' => __('This status cannot be deleted because it is in use.'),
            ]);
        }

        DB::transaction(fn () => $status->delete());
    }

    /**
     * The foreign keys to statuses are RESTRICT, but a soft delete does not trigger them, so every table
     * with a status is checked here, deleted records included.
     */
    private function inUse(Status $status): bool
    {
        $models = [Contact::class, Opportunity::class, Quote::class, Invoice::class, Payment::class, Event::class];

        foreach ($models as $model) {
            if ($model::withTrashed()->where('status_id', $status->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
