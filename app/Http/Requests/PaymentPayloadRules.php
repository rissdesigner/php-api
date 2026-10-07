<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Status;
use Illuminate\Validation\Rule;

trait PaymentPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function paymentFieldRules(): array
    {
        return [
            'contact_id' => ['required', 'integer', Rule::exists(Contact::class, 'id')],
            'invoice_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Invoice::class, 'id')],
            'status_id' => ['required', 'integer', Rule::exists(Status::class, 'id')],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency_id' => ['required', 'integer', Rule::exists(Currency::class, 'id')],
            'payment_method_id' => ['required', 'integer', Rule::exists(PaymentMethod::class, 'id')],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
