<?php

namespace App\Http\Controllers;

use App\Http\Resources\LostReasonResource;
use App\Models\LostReason;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LostReasonController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return LostReasonResource::collection(
            LostReason::query()->orderBy('name')->get()
        );
    }
}
