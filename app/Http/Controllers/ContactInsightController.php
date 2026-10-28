<?php

namespace App\Http\Controllers;

use App\Enums\AiInsightType;
use App\Http\Requests\ContactInsightStoreRequest;
use App\Http\Resources\AiGenerationResource;
use App\Models\Contact;
use App\Models\User;
use App\Services\ContactInsightService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactInsightController extends Controller
{
    public function __construct(private ContactInsightService $insights) {}

    public function show(Request $request, Contact $contact, AiInsightType $type): JsonResponse|AiGenerationResource
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($contact->isVisibleTo($actor), 404);

        $generation = $this->insights->latest($contact, $type, $actor);

        return $generation === null
            ? response()->json(['data' => null])
            : new AiGenerationResource($generation);
    }

    public function store(ContactInsightStoreRequest $request, Contact $contact, AiInsightType $type): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($contact->isVisibleTo($actor), 404);

        $base = $request->baseEvent();
        abort_if($base !== null && ! $base->isVisibleTo($actor), 404);

        $generation = $this->insights->generate($contact, $type, $actor, $base);

        return (new AiGenerationResource($generation))
            ->response()
            ->setStatusCode(201);
    }
}
