<?php

namespace App\Http\Controllers;

use App\Http\Requests\TagIndexRequest;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TagController extends Controller
{
    public function index(TagIndexRequest $request): AnonymousResourceCollection
    {
        return TagResource::collection(
            Tag::query()
                ->applyFilters($request->filters())
                ->orderBy($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }
}
