<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyRequest;
use App\Http\Requests\QuoteIndexRequest;
use App\Http\Requests\QuoteStatusUpdateRequest;
use App\Http\Requests\QuoteStoreRequest;
use App\Http\Requests\QuoteUpdateRequest;
use App\Http\Resources\QuoteDetailResource;
use App\Http\Resources\QuoteListResource;
use App\Models\Quote;
use App\Services\DocumentPdfService;
use App\Services\QuoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class QuoteController extends Controller
{
    public function __construct(
        private QuoteService $quotes,
        private DocumentPdfService $documents,
    ) {}

    public function index(QuoteIndexRequest $request): AnonymousResourceCollection
    {
        return QuoteListResource::collection(
            Quote::query()
                ->visibleTo($request->user())
                ->with([
                    'sale:id,slug,user_id',
                    'sale.user:id,name,login',
                    'contact:id,name',
                    'status',
                    'currency',
                    'parentQuote:id,slug',
                    'createdBy:id,name,login',
                ])
                ->withLockFlags()
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Quote $quote): QuoteDetailResource
    {
        abort_unless($quote->isVisibleTo($request->user()), 404);

        return new QuoteDetailResource($this->loadDetail($quote));
    }

    public function pdf(Request $request, Quote $quote): Response
    {
        abort_unless($quote->isVisibleTo($request->user()), 404);

        $data = $this->documents->quoteData($quote);

        return $this->documents->render($data, "documents/quotes/{$quote->slug}.pdf");
    }

    public function store(QuoteStoreRequest $request): JsonResponse
    {
        $quote = $this->quotes->create($request->validated(), $request->user());

        return (new QuoteDetailResource($this->loadDetail($quote)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(QuoteUpdateRequest $request, Quote $quote): QuoteDetailResource
    {
        $quote = $this->quotes->update($quote, $request->validated(), $request->user());

        return new QuoteDetailResource($this->loadDetail($quote));
    }

    public function updateStatus(QuoteStatusUpdateRequest $request, Quote $quote): QuoteDetailResource
    {
        $quote = $this->quotes->updateStatus($quote, (int) $request->validated('status_id'), $request->user());

        return new QuoteDetailResource($this->loadDetail($quote));
    }

    public function destroy(DestroyRequest $request, Quote $quote): JsonResponse
    {
        $this->quotes->destroy($quote, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('Deleted.')]);
    }

    public function cloneQuote(Request $request, Quote $quote): JsonResponse
    {
        $copy = $this->quotes->cloneQuote($quote, $request->user());

        return (new QuoteDetailResource($this->loadDetail($copy)))
            ->response()
            ->setStatusCode(201);
    }

    private function loadDetail(Quote $quote): Quote
    {
        $quote->load([
            'sale:id,slug,user_id',
            'sale.user:id,name,login',
            'sale.opportunity.sale:id,slug',
            'sale.opportunity.contact:id,name',
            'sale.opportunity.user:id,name,login',
            'sale.opportunity.status',
            'sale.opportunity.currency',
            'contact',
            'status',
            'currency',
            'parentQuote.sale:id,slug',
            'createdBy:id,name,login',
            'items.product',
            'items.taxes.tax',
            'invoices:id,slug,quote_id',
        ]);

        return $quote;
    }
}
