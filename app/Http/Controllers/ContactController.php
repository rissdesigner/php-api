<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactIndexRequest;
use App\Http\Requests\ContactStoreRequest;
use App\Http\Requests\ContactUpdateRequest;
use App\Http\Resources\ContactDetailResource;
use App\Http\Resources\ContactListResource;
use App\Models\Contact;
use App\Services\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactController extends Controller
{
    public function __construct(private ContactService $contacts) {}

    public function index(ContactIndexRequest $request): AnonymousResourceCollection
    {
        return $this->list($request, false);
    }

    public function customers(ContactIndexRequest $request): AnonymousResourceCollection
    {
        return $this->list($request, true);
    }

    public function show(Contact $contact): ContactDetailResource
    {
        return new ContactDetailResource($this->loadDetail($contact));
    }

    public function store(ContactStoreRequest $request): JsonResponse
    {
        $contact = $this->contacts->store($request->validated(), $request->user());

        return (new ContactDetailResource($this->loadDetail($contact)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(ContactUpdateRequest $request, Contact $contact): ContactDetailResource
    {
        $contact = $this->contacts->update($contact, $request->validated(), $request->user());

        return new ContactDetailResource($this->loadDetail($contact));
    }

    public function destroy(Request $request, Contact $contact): JsonResponse
    {
        $this->contacts->destroy($contact, $request->user());

        return response()->json(['message' => __('Deleted.')]);
    }

    private function loadDetail(Contact $contact): Contact
    {
        $contact->load([
            'user:id,name,login',
            'business',
            'status',
            'phones',
            'addresses.country',
            'addresses.state',
            'contacts',
            'events',
        ]);

        return $contact;
    }

    private function list(ContactIndexRequest $request, bool $clientsOnly): AnonymousResourceCollection
    {
        $query = Contact::query()
            ->with([
                'user:id,name,login',
                'company:id,name',
                'business',
                'status',
                'mainPhone.country',
                'mainAddress.country',
                'mainAddress.state',
            ])
            ->withCount([
                'addresses',
                'phones',
                'contacts',
                'events as pending_events_count' => fn ($events) => $events->where('status', 'pending'),
            ]);

        if ($clientsOnly) {
            $query->whereNotNull('client_at');
        }

        return ContactListResource::collection(
            $query->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }
}
