<?php

namespace App\Http\Controllers;

use App\Http\Resources\SaleResource;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function show(Request $request, Sale $sale): SaleResource
    {
        abort_unless($sale->isVisibleTo($request->user()), 404);

        $sale->load([
            'contact:id,name',
            'opportunity.contact:id,name',
            'opportunity.user:id,name,login',
            'opportunity.status',
            'opportunity.currency',
            'quotes' => fn (Relation $query) => $query->withLockFlags()->orderBy('id'),
            'quotes.contact:id,name',
            'quotes.parentQuote:id,slug',
            'quotes.status',
            'quotes.currency',
            'quotes.createdBy:id,name,login',
            'invoices' => fn (Relation $query) => $query->withPaidAmount()->withLockFlags()->orderBy('id'),
            'invoices.contact:id,name',
            'invoices.status',
            'invoices.currency',
            'payments' => fn (Relation $query) => $query->orderBy('id'),
            'payments.contact:id,name',
            'payments.invoice' => fn (Relation $query) => $query->withPaidAmount(),
            'payments.invoice.currency',
            'payments.status',
            'payments.currency',
            'payments.paymentMethod',
            'payments.createdBy:id,name,login',
        ]);

        $sale->opportunity?->setRelation('sale', $sale);
        $sale->quotes->each(fn ($quote) => $quote->setRelation('sale', $sale));
        $sale->invoices->each(fn ($invoice) => $invoice->setRelation('sale', $sale));
        $sale->payments->each(fn ($payment) => $payment->setRelation('sale', $sale));

        return new SaleResource($sale);
    }
}
