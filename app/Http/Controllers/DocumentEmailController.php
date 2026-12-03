<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Quote;
use App\Services\DocumentEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentEmailController extends Controller
{
    public function __construct(private DocumentEmailService $emails) {}

    public function draftQuote(Request $request, Quote $quote): JsonResponse
    {
        return $this->draft($request, $quote);
    }

    public function draftInvoice(Request $request, Invoice $invoice): JsonResponse
    {
        return $this->draft($request, $invoice);
    }

    private function draft(Request $request, Quote|Invoice $document): JsonResponse
    {
        abort_unless($document->isVisibleTo($request->user()), 404);

        return response()->json([
            'data' => $this->emails->draft($document, $request->user()),
        ]);
    }
}
