<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyRequest;
use App\Http\Requests\EventIndexRequest;
use App\Http\Requests\EventStatusUpdateRequest;
use App\Http\Requests\EventStoreRequest;
use App\Http\Requests\EventUpdateRequest;
use App\Http\Resources\EventDetailResource;
use App\Http\Resources\EventListResource;
use App\Models\Event;
use App\Services\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventController extends Controller
{
    public function __construct(private EventService $events) {}

    public function index(EventIndexRequest $request): AnonymousResourceCollection
    {
        return EventListResource::collection(
            Event::query()
                ->visibleTo($request->user())
                ->with([
                    'contact:id,name',
                    'user:id,name,login',
                    'sale:id,slug,user_id',
                    'sale.user:id,name,login',
                    'eventType',
                    'status',
                ])
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Event $event): EventDetailResource
    {
        abort_unless($event->isVisibleTo($request->user()), 404);

        return new EventDetailResource($event->load($this->relations()));
    }

    public function store(EventStoreRequest $request): JsonResponse
    {
        $event = $this->events->create($request->validated(), $request->user());

        return (new EventDetailResource($event->load($this->relations())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(EventUpdateRequest $request, Event $event): EventDetailResource
    {
        $event = $this->events->update($event, $request->validated(), $request->user());

        return new EventDetailResource($event->load($this->relations()));
    }

    public function updateStatus(EventStatusUpdateRequest $request, Event $event): EventDetailResource
    {
        $event = $this->events->updateStatus($event, $request->validated(), $request->user());

        return new EventDetailResource($event->load($this->relations()));
    }

    public function destroy(DestroyRequest $request, Event $event): JsonResponse
    {
        $this->events->destroy($event, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('Deleted.')]);
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'eventType',
            'status',
            'sale:id,slug,user_id',
            'sale.user:id,name,login',
            'opportunity:id,slug,name',
            'user:id,name,login',
            'updatedBy:id,name,login',
            'contact:id,name',
        ];
    }
}
