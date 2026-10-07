<?php

namespace App\Http\Requests;

use App\Enums\EventDirection;
use App\Enums\EventOutcome;
use App\Models\Contact;
use App\Models\EventType;
use App\Models\Opportunity;
use App\Models\Sale;
use App\Models\Status;
use App\Models\User;
use Illuminate\Validation\Rule;

trait EventPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function eventFieldRules(): array
    {
        return [
            'contact_id' => ['required', 'integer', Rule::exists(Contact::class, 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255'],
            'event_type_id' => ['required', 'integer', Rule::exists(EventType::class, 'id')->whereNull('deleted_at')],
            'status_id' => ['required', 'integer', Rule::exists(Status::class, 'id')],
            'direction' => ['sometimes', 'nullable', Rule::enum(EventDirection::class)],
            'outcome' => ['sometimes', 'nullable', Rule::enum(EventOutcome::class)],
            'description' => ['sometimes', 'nullable', 'string'],
            'start_at' => ['required', 'date'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1440'],
            'end_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_at'],
            'completed_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sale_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Sale::class, 'id')],
            'opportunity_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Opportunity::class, 'id')],
            'user_id' => ['sometimes', 'integer', Rule::exists(User::class, 'id')],
        ];
    }
}
