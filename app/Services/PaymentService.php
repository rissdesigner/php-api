<?php

namespace App\Services;

use App\Enums\StatusType;
use App\Models\Currency;
use App\Models\Payment;
use App\Models\Status;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Payment
    {
        return DB::transaction(function () use ($data, $actor): Payment {
            $status = Status::query()->findOrFail($data['status_id']);
            $currency = Currency::query()->findOrFail($data['currency_id']);

            if ($status->type !== StatusType::Payment) {
                throw ValidationException::withMessages([
                    'status_id' => __('The selected status is invalid for a payment.'),
                ]);
            }

            return Payment::query()->create([
                'invoice_id' => $data['invoice_id'] ?? null,
                'status_id' => $status->id,
                'payment_date' => $data['payment_date'],
                'amount' => $data['amount'],
                'currency_id' => $currency->id,
                'exchange_rate' => $currency->rate,
                'payment_method_id' => $data['payment_method_id'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);
        });
    }
}
