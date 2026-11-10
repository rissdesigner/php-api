<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssistantConversationIndexRequest;
use App\Http\Requests\AssistantQuestionRequest;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AssistantConversationController extends Controller
{
    public function __construct(private AssistantService $assistant) {}

    public function index(AssistantConversationIndexRequest $request): AnonymousResourceCollection
    {
        return AiConversationResource::collection(
            AiConversation::query()
                ->where('user_id', $request->user()->id)
                ->with('contact')
                ->applyFilters($request->filters())
                ->latest('updated_at')
                ->latest('id')
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, AiConversation $conversation): AiConversationResource
    {
        $this->ensureOwned($request, $conversation);

        return new AiConversationResource($conversation->load(['contact', 'messages']));
    }

    public function store(AssistantQuestionRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $contact = $request->contact();
        abort_if($contact !== null && ! $contact->isVisibleTo($actor), 404);

        $message = $this->assistant->start($actor, $request->question(), $contact);

        return (new AiMessageResource($message))->response()->setStatusCode(201);
    }

    public function message(AssistantQuestionRequest $request, AiConversation $conversation): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureOwned($request, $conversation);
        // A conversation started from a contact only searches that contact, so it closes when the contact is gone.
        abort_if($conversation->contact_id !== null && ! $conversation->contact?->isVisibleTo($actor), 404);

        $message = $this->assistant->ask($conversation, $request->question(), $actor);

        return (new AiMessageResource($message))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->ensureOwned($request, $conversation);

        $conversation->delete();

        return response()->json(['message' => __('Deleted.')]);
    }

    /**
     * Answers may quote notes private to their author, so a conversation is only visible to its owner.
     */
    private function ensureOwned(Request $request, AiConversation $conversation): void
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
    }
}
