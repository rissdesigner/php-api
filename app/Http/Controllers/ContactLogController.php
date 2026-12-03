<?php

namespace App\Http\Controllers;

use App\Enums\LogReaction;
use App\Enums\LogVisibility;
use App\Http\Requests\ContactLogAttachmentStoreRequest;
use App\Http\Requests\ContactLogIndexRequest;
use App\Http\Requests\ContactLogReactionIndexRequest;
use App\Http\Requests\ContactLogReactionStoreRequest;
use App\Http\Requests\ContactLogStoreRequest;
use App\Http\Requests\ContactLogUpdateRequest;
use App\Http\Resources\ContactLogDetailResource;
use App\Http\Resources\ContactLogListResource;
use App\Http\Resources\LogReactionUserResource;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\User;
use App\Services\ContactLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactLogController extends Controller
{
    public function __construct(private ContactLogService $logs) {}

    public function index(ContactLogIndexRequest $request, Contact $contact): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();

        return ContactLogListResource::collection(
            ContactLog::query()
                ->where('contact_id', $contact->id)
                ->visibleTo($actor)
                ->with([
                    'createdBy:id,name,login',
                    'updatedBy:id,name,login',
                    'email:id,subject,to,bcc,status',
                    'reactions' => fn ($query) => $query->where('user_id', $actor->id),
                ])
                ->withCount([
                    'replies',
                    'attachments',
                    'reactions as likes_count' => fn ($query) => $query->where('reaction', 'like'),
                    'reactions as dislikes_count' => fn ($query) => $query->where('reaction', 'dislike'),
                ])
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Contact $contact, ContactLog $log): ContactLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);

        return new ContactLogDetailResource($this->loadDetail($log, $actor));
    }

    public function store(ContactLogStoreRequest $request, Contact $contact): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $log = $this->logs->store($contact, $request->validated(), $actor);

        return (new ContactLogDetailResource($this->loadDetail($log, $actor)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(ContactLogUpdateRequest $request, Contact $contact, ContactLog $log): ContactLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);
        $this->ensureEditable($log, $actor, 'POST_CONTACT_ID_LOG');

        $log = $this->logs->update($log, $request->validated(), $actor);

        return new ContactLogDetailResource($this->loadDetail($log, $actor));
    }

    public function destroy(Request $request, Contact $contact, ContactLog $log): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);
        $this->ensureEditable($log, $actor, 'DELETE_CONTACT_ID_LOG_ID');

        $this->logs->destroy($log, $actor);

        return response()->json(['message' => __('Deleted.')]);
    }

    public function storeAttachment(
        ContactLogAttachmentStoreRequest $request,
        Contact $contact,
        ContactLog $log
    ): ContactLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->storeAttachment($log, $request->file('file'));

        return new ContactLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function destroyAttachment(
        Request $request,
        Contact $contact,
        ContactLog $log,
        ContactLogAttachment $attachment
    ): ContactLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);
        abort_if($attachment->contact_log_id !== $log->id, 404);

        $this->logs->destroyAttachment($attachment);

        return new ContactLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function storeReaction(
        ContactLogReactionStoreRequest $request,
        Contact $contact,
        ContactLog $log
    ): ContactLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->upsertReaction($log, $actor, $request->enum('reaction', LogReaction::class));

        return new ContactLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function destroyReaction(Request $request, Contact $contact, ContactLog $log): ContactLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->removeReaction($log, $actor);

        return new ContactLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function indexReactions(
        ContactLogReactionIndexRequest $request,
        Contact $contact,
        ContactLog $log
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToContact($contact, $log);
        $this->ensureVisible($log, $actor);

        $query = $log->reactions()->with('user:id,name,login');

        if ($reaction = $request->reactionFilter()) {
            $query->where('reaction', $reaction);
        }

        return LogReactionUserResource::collection($query->get());
    }

    private function loadDetail(ContactLog $log, User $actor): ContactLog
    {
        unset($actor);

        return $log->load([
            'createdBy:id,name,login',
            'updatedBy:id,name,login',
            'email:id,subject,to,bcc,status',
            'attachments',
            'reactions.user:id,name,login',
        ])->loadCount([
            'reactions as likes_count' => fn ($query) => $query->where('reaction', 'like'),
            'reactions as dislikes_count' => fn ($query) => $query->where('reaction', 'dislike'),
        ]);
    }

    private function ensureBelongsToContact(Contact $contact, ContactLog $log): void
    {
        abort_if($log->contact_id !== $contact->id, 404);
    }

    private function ensureVisible(ContactLog $log, User $actor): void
    {
        if ($log->type === LogVisibility::Private && $log->created_by !== $actor->id) {
            abort(404);
        }
    }

    private function ensureEditable(ContactLog $log, User $actor, string $slug): void
    {
        if ($log->created_by === $actor->id || $actor->hasPermission($slug)) {
            return;
        }

        abort(403, __('Forbidden.'));
    }
}
