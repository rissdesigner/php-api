<?php

namespace App\Http\Controllers;

use App\Http\Resources\EventTypeResource;
use App\Models\EventType;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return EventTypeResource::collection(
            EventType::query()->orderBy('name')->get()
        );
    }
}
