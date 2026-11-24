<?php

namespace App\Http\Controllers;

use App\Enums\StatusLifecycle;
use App\Http\Requests\ContactImageStoreRequest;
use App\Http\Requests\ContactIndexRequest;
use App\Http\Requests\ContactStatusUpdateRequest;
use App\Http\Requests\ContactStoreRequest;
use App\Http\Requests\ContactUpdateRequest;
use App\Http\Requests\DestroyRequest;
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

    public function show(Request $request, Contact $contact): ContactDetailResource
    {
        abort_unless($contact->isVisibleTo($request->user()), 404);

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

    public function destroy(DestroyRequest $request, Contact $contact): JsonResponse
    {
        $this->contacts->destroy($contact, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('Deleted.')]);
    }

    public function storeImage(ContactImageStoreRequest $request, Contact $contact): ContactDetailResource
    {
        $contact = $this->contacts->storeImage($contact, $request->file('image'), $request->user());

        return new ContactDetailResource($this->loadDetail($contact));
    }

    public function destroyImage(Request $request, Contact $contact): ContactDetailResource
    {
        $contact = $this->contacts->deleteImage($contact, $request->user());

        return new ContactDetailResource($this->loadDetail($contact));
    }

    public function updateStatus(ContactStatusUpdateRequest $request, Contact $contact): ContactDetailResource
    {
        $contact = $this->contacts->updateStatus(
            $contact,
            $request->validated('status_id'),
            $request->user()
        );

        return new ContactDetailResource($this->loadDetail($contact));
    }

    private function loadDetail(Contact $contact): Contact
    {
        $contact->load([
            'user:id,name,login',
            'business',
            'contactOrigin',
            'companyContact:id,name',
            'status',
            'phones.country',
            'addresses.country',
            'addresses.state',
            'contacts',
            'events.eventType',
            'events.status',
            'tags',
        ]);

        return $contact;
    }

    private function list(ContactIndexRequest $request, bool $clientsOnly): AnonymousResourceCollection
    {
        $query = Contact::query()
            ->visibleTo($request->user())
            ->with([
                'user:id,name,login',
                'companyContact:id,name',
                'business',
                'status',
                'mainPhone.country',
                'mainAddress.country',
                'mainAddress.state',
                'primaryContact' => fn ($query) => $query->select('contacts.id', 'contacts.name', 'contacts.company_contact_id'),
            ])
            ->withCount([
                'addresses',
                'phones',
                'contacts',
                'events as pending_events_count' => fn ($events) => $events->whereHas(
                    'status',
                    fn ($status) => $status->lifecycle(StatusLifecycle::Draft, StatusLifecycle::Active)
                ),
            ])
            ->withLockFlags();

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
