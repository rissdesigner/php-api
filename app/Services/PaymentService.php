<?php

namespace App\Services;

use App\Enums\StatusType;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Status;
use App\Models\User;
use App\Services\Concerns\GuardsLockedRecords;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    use GuardsLockedRecords;

    private const BALANCE_TOLERANCE = '0.01';

    public function __construct(
        private SaleLogService $logs,
        private ExchangeRateService $exchangeRates,
        private SequenceService $sequences,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Payment
    {
        return DB::transaction(function () use ($data, $actor): Payment {
            $contact = Contact::query()->findOrFail($data['contact_id']);
            $status = $this->resolveStatus($data['status_id']);
            $currency = Currency::query()->findOrFail($data['currency_id']);
            $invoice = $this->lockInvoices([$data['invoice_id'] ?? null])->first();
            $this->validateInvoice($invoice, $contact->id, null);

            $payment = Payment::query()->create([
                ...$this->attributes($data, $status),
                'slug' => $this->sequences->generateFolio('payment'),
                'sale_id' => $invoice?->sale_id,
                'contact_id' => $contact->id,
                'currency_id' => $currency->id,
                'exchange_rate' => $this->exchangeRates->rateFor($currency),
                'created_by' => $actor->id,
            ]);

            $this->settleInvoice($invoice, $payment, $status, $actor);

            return $payment;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Payment $payment, array $data, User $actor): Payment
    {
        return DB::transaction(function () use ($payment, $data, $actor): Payment {
            $this->assertEditable($payment->status);
            $contact = Contact::query()->findOrFail($data['contact_id']);
            $status = $this->resolveStatus($data['status_id']);
            $previousInvoiceId = $payment->invoice_id;
            $invoices = $this->lockInvoices([$previousInvoiceId, $data['invoice_id'] ?? null]);
            $invoice = empty($data['invoice_id']) ? null : $invoices->get($data['invoice_id']);
            $this->validateInvoice($invoice, $contact->id, $payment);

            if ((int) $payment->currency_id !== (int) $data['currency_id']) {
                $currency = Currency::query()->findOrFail($data['currency_id']);
                $payment->fill(['currency_id' => $currency->id, 'exchange_rate' => $this->exchangeRates->rateFor($currency)]);
            }

            $payment->fill([
                ...$this->attributes($data, $status),
                'sale_id' => $invoice?->sale_id,
                'contact_id' => $contact->id,
            ]);
            $payment->save();

            $this->settleInvoice($invoice, $payment, $status, $actor);

            if ($previousInvoiceId !== null && $previousInvoiceId !== $invoice?->id) {
                $this->syncInvoiceStatus($invoices->get($previousInvoiceId), $actor);
            }

            return $payment;
        });
    }

    /**
     * Changes only the status, then re-syncs the linked invoice like a full update does.
     */
    public function updateStatus(Payment $payment, int $statusId, User $actor): Payment
    {
        return DB::transaction(function () use ($payment, $statusId, $actor): Payment {
            $status = $this->resolveStatus($statusId);

            if ((int) $payment->status_id === $status->id) {
                return $payment;
            }

            $invoice = $this->lockInvoices([$payment->invoice_id])->first();

            $payment->update(['status_id' => $status->id]);
            $this->settleInvoice($invoice, $payment, $status, $actor);

            return $payment;
        });
    }

    public function destroy(Payment $payment, User $actor, string $reason): void
    {
        DB::transaction(function () use ($payment, $actor, $reason): void {
            $invoice = $this->lockInvoices([$payment->invoice_id])->first();

            $payment->update(['deleted_reason' => $reason]);
            $payment->delete();

            if ($invoice !== null) {
                $this->syncInvoiceStatus($invoice, $actor);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, Status $status): array
    {
        return [
            'invoice_id' => $data['invoice_id'] ?? null,
            'status_id' => $status->id,
            'payment_date' => $data['payment_date'],
            'amount' => $data['amount'],
            'payment_method_id' => $data['payment_method_id'],
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * Locks in id order so concurrent payments moving between the same invoices cannot deadlock.
     *
     * @param  list<int|string|null>  $ids
     * @return Collection<int, Invoice>
     */
    private function lockInvoices(array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return collect();
        }

        return Invoice::query()
            ->with(['status', 'currency'])
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    private function validateInvoice(?Invoice $invoice, int $contactId, ?Payment $current): void
    {
        if ($invoice === null) {
            return;
        }

        if ($invoice->contact_id !== $contactId) {
            throw ValidationException::withMessages([
                'invoice_id' => __('The invoice does not belong to the selected contact.'),
            ]);
        }

        $alreadyLinked = $current !== null && $current->invoice_id === $invoice->id;

        if ($invoice->status?->code === 'INV_CANCELLED' && ! $alreadyLinked) {
            throw ValidationException::withMessages([
                'invoice_id' => __('A cancelled invoice does not accept payments.'),
            ]);
        }
    }

    private function settleInvoice(?Invoice $invoice, Payment $payment, Status $status, User $actor): void
    {
        if ($invoice === null) {
            return;
        }

        if ($status->code === 'PAY_APPLIED') {
            $this->assertWithinBalance($invoice, $payment);
        }

        $this->syncInvoiceStatus($invoice, $actor);
    }

    private function assertWithinBalance(Invoice $invoice, Payment $payment): void
    {
        $paid = $invoice->paidAmount();

        if (bccomp($paid, bcadd((string) $invoice->total, self::BALANCE_TOLERANCE, 2), 2) <= 0) {
            return;
        }

        $applied = $invoice->toInvoiceCurrency(bcmul((string) $payment->amount, (string) $payment->exchange_rate, 6));
        $available = bcadd(bcsub((string) $invoice->total, $paid, 2), $applied, 2);

        throw ValidationException::withMessages([
            'amount' => __('The amount exceeds the invoice balance (:balance :currency).', [
                'balance' => $available,
                'currency' => $invoice->currency?->slug,
            ]),
        ]);
    }

    private function syncInvoiceStatus(Invoice $invoice, User $actor): void
    {
        $current = $invoice->status;

        if ($current?->code === 'INV_CANCELLED') {
            return;
        }

        $covered = bccomp($invoice->balance(), self::BALANCE_TOLERANCE, 2) <= 0;
        $code = match (true) {
            $covered && $current?->code !== 'INV_PAID' => 'INV_PAID',
            ! $covered && $current?->code === 'INV_PAID' => 'INV_ISSUED',
            default => null,
        };

        if ($code === null) {
            return;
        }

        $next = Status::query()->where('code', $code)->firstOrFail();
        $invoice->update([
            'status_id' => $next->id,
            'paid_at' => $code === 'INV_PAID' ? $invoice->payments()->applied()->max('payment_date') : null,
        ]);
        $invoice->setRelation('status', $next);
        $this->logs->recordStatusChange($invoice->sale_id, $current, $next, $actor);
    }

    private function resolveStatus(int $statusId): Status
    {
        $status = Status::query()->findOrFail($statusId);

        if ($status->type !== StatusType::Payment) {
            throw ValidationException::withMessages([
                'status_id' => __('The selected status is invalid for a payment.'),
            ]);
        }

        return $status;
    }
}
