<?php

namespace App\Http\Controllers;

use App\Http\Requests\EventTimerStartRequest;
use App\Http\Resources\EventTimeLogResource;
use App\Http\Resources\EventTimerResource;
use App\Models\Event;
use App\Models\EventTimeLog;
use App\Services\EventTimerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventTimerController extends Controller
{
    public function __construct(private EventTimerService $timers) {}

    public function active(Request $request): JsonResponse
    {
        return $this->respond($this->timers->active($request->user()));
    }

    public function start(EventTimerStartRequest $request, Event $event): JsonResponse
    {
        $log = $this->timers->start($event->load('status'), $request->user(), $request->boolean('force'));

        return $this->respond($log);
    }

    public function pause(Request $request, Event $event): JsonResponse
    {
        $this->timers->pause($event, $request->user());

        return $this->respond($this->timers->active($request->user()));
    }

    public function sync(Request $request, Event $event): JsonResponse
    {
        $this->timers->sync($event, $request->user());

        return $this->respond($this->timers->active($request->user()));
    }

    public function logs(Event $event): AnonymousResourceCollection
    {
        return EventTimeLogResource::collection(
            $event->timeLogs()->with('user:id,name,login')->latest('started_at')->latest('id')->get()
        );
    }

    private function respond(?EventTimeLog $log): JsonResponse
    {
        if ($log === null) {
            return response()->json(['data' => null]);
        }

        return (new EventTimerResource($log->refresh()->load('event')))->response()->setStatusCode(200);
    }
}
