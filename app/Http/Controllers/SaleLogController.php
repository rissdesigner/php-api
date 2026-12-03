<?php

namespace App\Http\Controllers;

use App\Enums\LogReaction;
use App\Enums\LogVisibility;
use App\Http\Requests\SaleLogAttachmentStoreRequest;
use App\Http\Requests\SaleLogIndexRequest;
use App\Http\Requests\SaleLogReactionIndexRequest;
use App\Http\Requests\SaleLogReactionStoreRequest;
use App\Http\Requests\SaleLogStoreRequest;
use App\Http\Requests\SaleLogUpdateRequest;
use App\Http\Resources\LogReactionUserResource;
use App\Http\Resources\SaleLogDetailResource;
use App\Http\Resources\SaleLogListResource;
use App\Models\Sale;
use App\Models\SaleLog;
use App\Models\SaleLogAttachment;
use App\Models\User;
use App\Services\SaleLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SaleLogController extends Controller
{
    public function __construct(private SaleLogService $logs) {}

    public function index(SaleLogIndexRequest $request, Sale $sale): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();

        return SaleLogListResource::collection(
            SaleLog::query()
                ->where('sale_id', $sale->id)
                ->visibleTo($actor)
                ->with([
                    'createdBy:id,name,login',
                    'updatedBy:id,name,login',
                    'email:id,subject,to,bcc,status',
                    'reactions' => fn ($query) => $query->where('user_id', $actor->id),
                ])
                ->withCount([
                    'replies',
                    'attachments',
                    'reactions as likes_count' => fn ($query) => $query->where('reaction', 'like'),
                    'reactions as dislikes_count' => fn ($query) => $query->where('reaction', 'dislike'),
                ])
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Sale $sale, SaleLog $log): SaleLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);

        return new SaleLogDetailResource($this->loadDetail($log));
    }

    public function store(SaleLogStoreRequest $request, Sale $sale): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $log = $this->logs->store($sale, $request->validated(), $actor);

        return (new SaleLogDetailResource($this->loadDetail($log)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(SaleLogUpdateRequest $request, Sale $sale, SaleLog $log): SaleLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);
        $this->ensureEditable($log, $actor, 'POST_SALE_ID_LOG');

        $log = $this->logs->update($log, $request->validated(), $actor);

        return new SaleLogDetailResource($this->loadDetail($log));
    }

    public function destroy(Request $request, Sale $sale, SaleLog $log): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);
        $this->ensureEditable($log, $actor, 'DELETE_SALE_ID_LOG_ID');

        $this->logs->destroy($log, $actor);

        return response()->json(['message' => __('Deleted.')]);
    }

    public function storeAttachment(
        SaleLogAttachmentStoreRequest $request,
        Sale $sale,
        SaleLog $log
    ): SaleLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->storeAttachment($log, $request->file('file'));

        return new SaleLogDetailResource($this->loadDetail($log->fresh() ?? $log));
    }

    public function destroyAttachment(
        Request $request,
        Sale $sale,
        SaleLog $log,
        SaleLogAttachment $attachment
    ): SaleLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);
        abort_if($attachment->sale_log_id !== $log->id, 404);

        $this->logs->destroyAttachment($attachment);

        return new SaleLogDetailResource($this->loadDetail($log->fresh() ?? $log));
    }

    public function storeReaction(
        SaleLogReactionStoreRequest $request,
        Sale $sale,
        SaleLog $log
    ): SaleLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->upsertReaction($log, $actor, $request->enum('reaction', LogReaction::class));

        return new SaleLogDetailResource($this->loadDetail($log->fresh() ?? $log));
    }

    public function destroyReaction(Request $request, Sale $sale, SaleLog $log): SaleLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->removeReaction($log, $actor);

        return new SaleLogDetailResource($this->loadDetail($log->fresh() ?? $log));
    }

    public function indexReactions(
        SaleLogReactionIndexRequest $request,
        Sale $sale,
        SaleLog $log
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToSale($sale, $log);
        $this->ensureVisible($log, $actor);

        $query = $log->reactions()->with('user:id,name,login');

        if ($reaction = $request->reactionFilter()) {
            $query->where('reaction', $reaction);
        }

        return LogReactionUserResource::collection($query->get());
    }

    private function loadDetail(SaleLog $log): SaleLog
    {
        return $log->load([
            'createdBy:id,name,login',
            'updatedBy:id,name,login',
            'email:id,subject,to,bcc,status',
            'attachments',
            'reactions.user:id,name,login',
        ])->loadCount([
            'replies',
            'attachments',
            'reactions as likes_count' => fn ($query) => $query->where('reaction', 'like'),
            'reactions as dislikes_count' => fn ($query) => $query->where('reaction', 'dislike'),
        ]);
    }

    private function ensureBelongsToSale(Sale $sale, SaleLog $log): void
    {
        abort_if($log->sale_id !== $sale->id, 404);
    }

    private function ensureVisible(SaleLog $log, User $actor): void
    {
        if ($log->type === LogVisibility::Private && $log->created_by !== $actor->id) {
            abort(404);
        }
    }

    private function ensureEditable(SaleLog $log, User $actor, string $slug): void
    {
        if ($log->created_by === $actor->id || $actor->hasPermission($slug)) {
            return;
        }

        abort(403, __('Forbidden.'));
    }
}
