<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactStatusIndexRequest;
use App\Http\Resources\ContactStatusResource;
use App\Models\ContactStatus;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactStatusController extends Controller
{
    public function index(ContactStatusIndexRequest $request): AnonymousResourceCollection
    {
        $query = ContactStatus::query();
        $filters = $request->filters();

        if (isset($filters['code'])) {
            $query->where('code', $filters['code']);
        }

        $sort = $request->sortColumn();
        $query->orderBy($sort, $request->sortDirection());

        return ContactStatusResource::collection(
            $query->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }
}
