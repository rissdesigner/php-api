<?php

namespace App\Http\Controllers;

use App\Http\Resources\ContactOriginResource;
use App\Models\ContactOrigin;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactOriginController extends Controller
{
    public function catalog(): AnonymousResourceCollection
    {
        return ContactOriginResource::collection(
            ContactOrigin::query()->orderBy('id')->get()
        );
    }
}
