<?php

namespace App\Services\Reports;

use App\Concerns\AppliesListFilters;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Status;
use App\Models\User;
use App\Services\Reports\Concerns\BuildsReportQueries;
use App\Services\SellerRevenue;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sales of a period: the invoices dated in it and the payments dated in it, whatever their status.
 * Paid and balance of an invoice are as of the end of the period (applied payments dated up to date_to).
 * Totals are in MXN with each document's exchange rate and follow SellerRevenue, like the dashboard, except
 * that they leave drafts out: the lists still show draft invoices and payments, the counts and cards do not.
 * Admins see every record; other users only the ones of their own sales and, among the payments without an
 * invoice, the ones of their contacts that GET /payments shows them.
 */
class SalesReport
{
    use AppliesListFilters, BuildsReportQueries;

    /**
     * Sort keys of GET /reports/sales/invoices. Besides INVOICE_FILTERS, they are also its filter keys.
     */
    public const INVOICE_SORTS = [
        'id', 'slug', 'status_id', 'currency_id', 'subtotal', 'discount', 'tax', 'total', 'paid_amount', 'balance',
        'payments_count', 'user_id', 'invoice_date', 'due_date',
    ];

    /**
     * Invoice filters that mean the same as in GET /invoices, applied by Invoice::scopeApplyFilters.
     */
    public const INVOICE_FILTERS = [
        'id', 'slug', 'sale_slug', 'contact_name', 'quote_slug', 'status_id', 'currency_id', 'subtotal', 'discount',
        'tax', 'total', 'invoice_date', 'due_date',
    ];

    /**
     * Sort keys of GET /reports/sales/payments. Besides PAYMENT_FILTERS, they are also its filter keys.
     */
    public const PAYMENT_SORTS = [
        'id', 'slug', 'invoice_id', 'status_id', 'payment_date', 'amount', 'currency_id', 'exchange_rate',
        'payment_method_id', 'reference', 'amount_mxn', 'user_id',
    ];

    /**
     * Payment filters that mean the same as in GET /payments, applied by Payment::scopeApplyFilters.
     */
    public const PAYMENT_FILTERS = [
        'id', 'slug', 'contact_name', 'invoice_slug', 'invoice_id', 'status_id', 'currency_id', 'payment_method_id',
        'amount', 'exchange_rate', 'payment_date',
    ];

    private const PAYMENT_RELATIONS = [
        'contact:id,name',
        'sale:id,slug',
        'status',
        'currency',
        'paymentMethod',
        'createdBy:id,name,login',
    ];

    public function __construct(private SellerRevenue $revenue) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function invoices(
        User $user,
        Carbon $from,
        Carbon $to,
        array $filters,
        string $sort,
        string $direction,
        int $perPage,
        int $page,
    ): LengthAwarePaginator {
        $query = $this->invoiceList($user, $from, $to);

        $query->applyFilters(array_intersect_key($filters, array_flip(self::INVOICE_FILTERS)));

        foreach ($filters as $key => $value) {
            match ($key) {
                'paid_amount', 'balance' => $this->constrainAmountMatch($query, "invoices.{$key}", (string) $value),
                'payments_count' => $query->where('invoices.payments_count', (int) $value),
                'user_id' => $this->constrainExactOrIn($query, 'invoices.user_id', (string) $value),
                default => null,
            };
        }

        $this->sortNullsLast($query, 'invoices', in_array($sort, self::INVOICE_SORTS, true) ? $sort : 'invoice_date', $direction);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function payments(
        User $user,
        Carbon $from,
        Carbon $to,
        array $filters,
        string $sort,
        string $direction,
        int $perPage,
        int $page,
    ): LengthAwarePaginator {
        $query = $this->paymentList($user, $from, $to);

        $query->applyFilters(array_intersect_key($filters, array_flip(self::PAYMENT_FILTERS)));

        foreach ($filters as $key => $value) {
            $value = (string) $value;

            match ($key) {
                'reference' => $query->whereLikeUnaccent('payments.reference', '%'.$this->escapeLike($value).'%'),
                'amount_mxn' => $this->constrainAmountMatch($query, 'payments.amount_mxn', $value),
                'user_id' => $this->constrainExactOrIn($query, 'payments.user_id', $value),
                default => null,
            };
        }

        $this->sortNullsLast($query, 'payments', in_array($sort, self::PAYMENT_SORTS, true) ? $sort : 'payment_date', $direction);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Cards and chart of the report in MXN, drafts left out. Sold and collected-of-the-sales also leave
     * cancelled invoices out; collected-in-the-period adds the applied payments of the payments table.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user, Carbon $from, Carbon $to): array
    {
        $invoices = DB::query()
            ->fromSub($this->invoiceRows($user, $from, $to), 'report')
            ->whereRaw('NOT is_draft')
            ->selectRaw('COUNT(*) AS invoices, COUNT(DISTINCT quote_id) AS quotes')
            ->selectRaw('SUM(invoiced_mxn) FILTER (WHERE NOT is_cancelled) AS invoiced')
            ->selectRaw('SUM(paid_base) FILTER (WHERE NOT is_cancelled) AS paid')
            ->first();
        $payments = DB::query()
            ->fromSub($this->paymentRows($user, $from, $to), 'report')
            ->whereRaw('NOT is_draft')
            ->selectRaw('COUNT(*) AS payments')
            ->selectRaw('SUM(amount_base) FILTER (WHERE is_applied) AS collected')
            ->first();
        $invoiced = $this->decimal($invoices->invoiced);
        $paid = $this->decimal($invoices->paid);

        return [
            'currency' => 'MXN',
            'invoiced_amount' => $invoiced,
            'invoiced_paid_amount' => $paid,
            'balance' => bcsub($invoiced, $paid, 2),
            'collected_amount' => $this->decimal($payments->collected),
            'quotes' => (int) $invoices->quotes,
            'invoices' => (int) $invoices->invoices,
            'payments' => (int) $payments->payments,
            'sellers' => $this->sellers($user, $from, $to),
        ];
    }

    /**
     * Every payment of the invoice, newest first, flagged when it counts in the paid amount as of $to.
     *
     * @return Collection<int, Payment>
     */
    public function invoicePayments(Invoice $invoice, Carbon $to): Collection
    {
        return Payment::query()
            ->where('invoice_id', $invoice->id)
            ->with(self::PAYMENT_RELATIONS)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get()
            ->each(fn (Payment $payment) => $payment->setAttribute(
                'counts_toward_paid',
                $payment->status?->code === 'PAY_APPLIED' && $payment->payment_date?->lte($to) === true
            ));
    }

    public function canSee(User $user, Invoice $invoice): bool
    {
        return $user->isAdmin() || $invoice->sale?->user_id === $user->id;
    }

    /**
     * Sold and collected of the period per seller (sales.user_id), most sold first.
     *
     * @return list<array{user_id: int|null, name: string|null, invoiced_amount: string, paid_amount: string}>
     */
    private function sellers(User $user, Carbon $from, Carbon $to): array
    {
        $totals = DB::query()
            ->fromSub($this->invoiceRows($user, $from, $to), 'report')
            ->whereRaw('NOT is_cancelled AND NOT is_draft')
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(invoiced_mxn) AS invoiced, SUM(paid_base) AS paid')
            ->orderByDesc('invoiced')
            ->get();
        $users = User::withTrashed()->whereIn('id', $totals->pluck('user_id')->filter())->get(['id', 'name', 'login'])->keyBy('id');

        return $totals->map(function (object $row) use ($users): array {
            $seller = $users->get($row->user_id);

            return [
                'user_id' => $row->user_id,
                'name' => $seller ? ($seller->name ?: $seller->login) : null,
                'invoiced_amount' => $this->decimal($row->invoiced),
                'paid_amount' => $this->decimal($row->paid),
            ];
        })->values()->all();
    }

    /**
     * The invoices of the period as models with the relations of SalesReportInvoiceResource; the report
     * columns (paid_amount, balance, is_cancelled…) are plain columns of `invoices`. See invoiceRows().
     *
     * @return Builder<Invoice>
     */
    public function invoiceList(User $user, Carbon $from, Carbon $to, ?Carbon $paidAsOf = null): Builder
    {
        return Invoice::query()
            ->fromSub($this->invoiceRows($user, $from, $to, $paidAsOf), 'invoices')
            ->select('invoices.*')
            ->withLockFlags()
            ->with(['sale:id,slug,user_id', 'sale.user:id,name,login', 'contact:id,name', 'quote:id,slug', 'createdBy:id,name,login', 'status', 'currency']);
    }

    /**
     * The payments of the period as models with the relations of SalesReportPaymentResource; the report
     * columns (user_id, amount_mxn…) are plain columns of `payments`. The seller's name comes from user_id
     * and not from the sale, so a deleted sale or a payment without one still shows it.
     *
     * @return Builder<Payment>
     */
    public function paymentList(User $user, Carbon $from, Carbon $to): Builder
    {
        return Payment::query()
            ->fromSub($this->paymentRows($user, $from, $to), 'payments')
            ->leftJoin('users AS sellers', 'sellers.id', '=', 'payments.user_id')
            ->select('payments.*', 'sellers.name AS user_name', 'sellers.login AS user_login')
            ->with([
                ...self::PAYMENT_RELATIONS,
                'invoice' => fn ($invoice) => $invoice->select('invoices.*')->addSelect(['paid_base' => $this->paidUpTo($to)]),
                'invoice.currency',
            ]);
    }

    /**
     * Invoices dated in the period, any status, with their paid amount and balance as of $paidAsOf (the end
     * of the period by default) and the count of their payments that are not drafts.
     * `paid_base` is in MXN, so Invoice::paidAmount() returns the same paid amount in the invoice's currency.
     * The accounts receivable report groups the pending ones by customer; the sellers report, by seller.
     *
     * @return Builder<Invoice>
     */
    public function invoiceRows(User $user, Carbon $from, Carbon $to, ?Carbon $paidAsOf = null): Builder
    {
        [$draftPayment, $draftPaymentBindings] = $this->draftCondition('payments');
        [$draftInvoice, $draftInvoiceBindings] = $this->draftCondition('invoices');
        $paid = DB::query()->selectSub($this->paidUpTo($paidAsOf ?? $to), 'paid_base');
        $payments = Payment::query()
            ->selectRaw('COUNT(*)')
            ->whereColumn('payments.invoice_id', 'invoices.id')
            ->whereRaw("NOT {$draftPayment}", $draftPaymentBindings);
        $cancelled = Status::query()->select('id')->where('code', 'INV_CANCELLED');
        $isCancelled = "invoices.status_id IN ({$cancelled->toSql()})";
        $paidAmount = 'ROUND(paid.paid_base / NULLIF(invoices.exchange_rate, 0), 2)';

        return $this->revenue->invoices($from, $to, $this->sellerId($user))
            ->leftJoinLateral($paid, 'paid')
            ->select('invoices.*')
            ->selectRaw('sales.user_id AS user_id')
            ->selectRaw(SellerRevenue::INVOICED_MXN.' AS invoiced_mxn')
            ->selectRaw('paid.paid_base')
            ->selectRaw("{$paidAmount} AS paid_amount")
            ->selectRaw("ROUND(CASE WHEN {$isCancelled} THEN 0 ELSE invoices.total - {$paidAmount} END, 2) AS balance", $cancelled->getBindings())
            ->selectRaw("{$isCancelled} AS is_cancelled", $cancelled->getBindings())
            ->selectRaw("{$draftInvoice} AS is_draft", $draftInvoiceBindings)
            ->selectSub($payments, 'payments_count');
    }

    /**
     * Payments dated in the period, any status, that the user can see in GET /payments, with their seller and
     * amount in MXN. The seller is the one of the payment's sale, even if the sale was deleted; a payment
     * without an invoice has no sale and counts for the owner of its contact. The sellers report counts the
     * ones that are not drafts and adds up the applied ones by seller.
     *
     * @return Builder<Payment>
     */
    public function paymentRows(User $user, Carbon $from, Carbon $to): Builder
    {
        [$draft, $draftBindings] = $this->draftCondition('payments');
        $applied = Status::query()->select('id')->where('code', 'PAY_APPLIED');
        $sellerId = $this->sellerId($user);
        $seller = 'COALESCE(sales.user_id, contacts.user_id)';

        return Payment::query()
            ->leftJoin('sales', 'sales.id', '=', 'payments.sale_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'payments.contact_id')
            ->visibleTo($user)
            ->when($sellerId !== null, fn (Builder $own) => $own->whereRaw("{$seller} = ?", [$sellerId]))
            ->whereDate('payments.payment_date', '>=', $from)
            ->whereDate('payments.payment_date', '<=', $to)
            ->select('payments.*')
            ->selectRaw("{$seller} AS user_id")
            ->selectRaw(SellerRevenue::PAID_MXN.' AS amount_base')
            ->selectRaw('ROUND('.SellerRevenue::PAID_MXN.', 2) AS amount_mxn')
            ->selectRaw("payments.status_id IN ({$applied->toSql()}) AS is_applied", $applied->getBindings())
            ->selectRaw("{$draft} AS is_draft", $draftBindings);
    }

    /**
     * Applied payments of the outer invoice in MXN dated up to $to, so its paid amount and balance are the
     * same in the invoices and in the payments of the report.
     *
     * @return Builder<Payment>
     */
    private function paidUpTo(Carbon $to): Builder
    {
        return Payment::appliedBaseTotalForInvoice()->whereDate('payments.payment_date', '<=', $to);
    }

    /**
     * Seller whose records the user sees: null (everyone) for admins, else themselves, as in the dashboard.
     */
    private function sellerId(User $user): ?int
    {
        return $user->isAdmin() ? null : $user->id;
    }
}
