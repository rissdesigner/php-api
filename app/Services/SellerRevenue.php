<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Status;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Invoiced and paid amounts of the sellers, shared by the dashboard and the sales goal summary so
 * both always show the same numbers. Invoices and payments belong to the seller of their sale.
 */
class SellerRevenue
{
    public const INVOICED_MXN = 'invoices.total * invoices.exchange_rate';

    public const PAID_MXN = 'payments.amount * payments.exchange_rate';

    /**
     * Invoices dated in the period, any status.
     *
     * @return Builder<Invoice>
     */
    public function invoices(Carbon $from, Carbon $to, ?int $userId): Builder
    {
        return $this->ownedBy($this->joinSale(Invoice::query(), 'invoices'), $userId)
            ->whereDate('invoices.invoice_date', '>=', $from)
            ->whereDate('invoices.invoice_date', '<=', $to);
    }

    /**
     * What counts as invoiced: invoices dated in the period that are not cancelled.
     *
     * @return Builder<Invoice>
     */
    public function invoiced(Carbon $from, Carbon $to, ?int $userId): Builder
    {
        return $this->invoices($from, $to, $userId)
            ->whereNotIn('invoices.status_id', Status::query()->select('id')->where('code', 'INV_CANCELLED'));
    }

    /**
     * What counts as paid: applied payments dated in the period.
     *
     * @return Builder<Payment>
     */
    public function paid(Carbon $from, Carbon $to, ?int $userId): Builder
    {
        return $this->ownedBy($this->joinSale(Payment::query(), 'payments'), $userId)
            ->applied()
            ->whereDate('payments.payment_date', '>=', $from)
            ->whereDate('payments.payment_date', '<=', $to);
    }

    /**
     * @return Collection<int, mixed> sales.user_id => amount
     */
    public function invoicedPerSeller(Carbon $from, Carbon $to, ?int $userId): Collection
    {
        return $this->perSeller($this->invoiced($from, $to, $userId), self::INVOICED_MXN);
    }

    /**
     * @return Collection<int, mixed> sales.user_id => amount
     */
    public function paidPerSeller(Carbon $from, Carbon $to, ?int $userId): Collection
    {
        return $this->perSeller($this->paid($from, $to, $userId), self::PAID_MXN);
    }

    /**
     * @return Collection<int, mixed>
     */
    private function perSeller(Builder $query, string $amount): Collection
    {
        return $query->groupBy('sales.user_id')
            ->toBase()
            ->selectRaw("sales.user_id, SUM({$amount}) AS amount")
            ->get()
            ->pluck('amount', 'user_id');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function joinSale(Builder $query, string $table): Builder
    {
        return $query->join('sales', 'sales.id', '=', "{$table}.sale_id")->whereNull('sales.deleted_at');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function ownedBy(Builder $query, ?int $userId): Builder
    {
        return $query->when($userId !== null, fn (Builder $owned) => $owned->where('sales.user_id', $userId));
    }
}
