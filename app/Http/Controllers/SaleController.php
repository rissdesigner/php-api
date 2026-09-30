<?php

namespace App\Http\Controllers;

use App\Http\Resources\SaleResource;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Relations\Relation;

class SaleController extends Controller
{
    public function show(Sale $sale): SaleResource
    {
        $sale->load([
            'contact:id,name',
            'opportunity.contact:id,name',
            'opportunity.user:id,name,login',
            'opportunity.status',
            'opportunity.currency',
            'quotes' => fn (Relation $query) => $query->orderBy('id'),
            'quotes.contact:id,name',
            'quotes.parentQuote:id,slug',
            'quotes.status',
            'quotes.currency',
            'quotes.createdBy:id,name,login',
            'invoices' => fn (Relation $query) => $query->orderBy('id'),
            'invoices.contact:id,name',
            'invoices.status',
            'invoices.currency',
        ]);

        $sale->opportunity?->setRelation('sale', $sale);
        $sale->quotes->each(fn ($quote) => $quote->setRelation('sale', $sale));
        $sale->invoices->each(fn ($invoice) => $invoice->setRelation('sale', $sale));

        return new SaleResource($sale);
    }
}
