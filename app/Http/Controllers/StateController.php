<?php

namespace App\Http\Controllers;

use App\Http\Requests\StateIndexRequest;
use App\Http\Resources\StateResource;
use App\Models\State;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StateController extends Controller
{
    public function index(StateIndexRequest $request): AnonymousResourceCollection
    {
        return StateResource::collection(
            State::query()
                ->where('country_id', $request->countryId())
                ->orderBy('name')
                ->get()
        );
    }
}
