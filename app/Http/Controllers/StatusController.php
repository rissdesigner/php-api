<?php

namespace App\Http\Controllers;

use App\Enums\StatusType;
use App\Http\Requests\StatusIndexRequest;
use App\Http\Requests\StatusStoreRequest;
use App\Http\Requests\StatusUpdateRequest;
use App\Http\Resources\StatusResource;
use App\Models\Status;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class StatusController extends Controller
{
    public function __construct(private StatusService $statuses) {}

    public function index(StatusIndexRequest $request): AnonymousResourceCollection
    {
        $query = Status::query();
        $filters = $request->filters();

        foreach (['code', 'name', 'name_spanish', 'color', 'type', 'status'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        foreach (['id', 'order', 'priority'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, (int) $filters[$column]);
            }
        }

        $sort = $request->sortColumn();
        // Several statuses share the same order; the id keeps ties and pagination stable on PostgreSQL.
        $query->orderBy($sort, $request->sortDirection())->orderBy('id');

        return StatusResource::collection(
            $query->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function byType(string $statusType): AnonymousResourceCollection
    {
        $allowedTypes = array_map(fn (StatusType $type) => $type->value, StatusType::cases());

        if (! in_array($statusType, $allowedTypes, true)) {
            throw ValidationException::withMessages([
                'statusType' => __('The selected status type is invalid.'),
            ]);
        }

        return StatusResource::collection(
            Status::query()
                ->where('type', $statusType)
                ->orderBy('order')
                ->get()
        );
    }

    public function show(Status $status): StatusResource
    {
        return new StatusResource($status);
    }

    public function store(StatusStoreRequest $request): JsonResponse
    {
        $status = $this->statuses->store($request->validated());

        return (new StatusResource($status))
            ->response()
            ->setStatusCode(201);
    }

    public function update(StatusUpdateRequest $request, Status $status): StatusResource
    {
        $status = $this->statuses->update($status, $request->validated());

        return new StatusResource($status);
    }

    public function destroy(Status $status): JsonResponse
    {
        $this->statuses->destroy($status);

        return response()->json(['message' => __('Deleted.')]);
    }
}
