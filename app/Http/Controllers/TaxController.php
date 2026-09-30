<?php

namespace App\Http\Controllers;

use App\Http\Resources\TaxResource;
use App\Models\Tax;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaxController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return TaxResource::collection(
            Tax::query()->orderBy('name')->get()
        );
    }
}
