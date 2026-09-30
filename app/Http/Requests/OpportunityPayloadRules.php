<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\LostReason;
use App\Models\Sale;
use App\Models\Status;
use App\Models\User;
use Illuminate\Validation\Rule;

trait OpportunityPayloadRules
{
    use NormalizesTagNames;

    /**
     * @return array<string, mixed>
     */
    protected function opportunityFieldRules(bool $creating): array
    {
        return [
            'contact_id' => [$creating ? 'required' : 'prohibited', 'integer', Rule::exists(Contact::class, 'id')],
            'sale_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Sale::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'currency_id' => ['required', 'integer', Rule::exists(Currency::class, 'id')],
            'amount' => ['required', 'numeric', 'min:0'],
            'score' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'status_id' => $creating
                ? ['required', 'integer', Rule::exists(Status::class, 'id')]
                : ['prohibited'],
            'lost_reason_id' => ['sometimes', 'nullable', 'integer', Rule::exists(LostReason::class, 'id')],
            'expected_close_date' => ['sometimes', 'nullable', 'date'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['required', 'string', 'max:255'],
        ];
    }
}
