<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactBusinessIndexRequest;
use App\Http\Resources\ContactBusinessResource;
use App\Models\ContactBusiness;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactBusinessController extends Controller
{
    public function index(ContactBusinessIndexRequest $request): AnonymousResourceCollection
    {
        $query = ContactBusiness::query();
        $filters = $request->filters();

        if (isset($filters['country_id'])) {
            $query->where('country_id', $filters['country_id']);
        }

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['code'])) {
            $query->where('code', $filters['code']);
        }

        if (isset($filters['name'])) {
            $query->whereLikeUnaccent('name', '%'.$filters['name'].'%');
        }

        $sort = $request->sortColumn();
        $query->orderBy($sort, $request->sortDirection());

        return ContactBusinessResource::collection(
            $query->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }
}
