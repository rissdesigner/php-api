<?php

namespace App\Http\Controllers;

use App\Enums\EmailStatus;
use App\Http\Requests\EmailCatalogIndexRequest;
use App\Http\Requests\EmailDraftRequest;
use App\Http\Requests\EmailIndexRequest;
use App\Http\Requests\EmailStoreRequest;
use App\Http\Resources\EmailCatalogResource;
use App\Http\Resources\EmailDetailResource;
use App\Http\Resources\EmailListResource;
use App\Models\Email;
use App\Models\EmailAttachment;
use App\Services\EmailService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmailController extends Controller
{
    public function __construct(private EmailService $emails) {}

    /**
     * Delivery status of the given emails, for the sender to follow them after sending. Same visibility as the
     * list (own emails, or all for an admin); ids the user cannot see are left out.
     */
    public function catalog(EmailCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return EmailCatalogResource::collection(
            Email::query()
                ->visibleTo($request->user())
                ->whereKey($request->ids())
                ->orderBy('emails.id')
                ->get(['id', 'subject', 'status', 'sent_at'])
        );
    }

    public function index(EmailIndexRequest $request): AnonymousResourceCollection
    {
        return EmailListResource::collection(
            Email::query()
                ->visibleTo($request->user())
                ->with(['createdBy:id,name,login', 'parent:id,subject', ...self::documentLabel()])
                ->withCount('attachments')
                ->applyFilters($request->filters())
                ->applySort($request->sortColumn(), $request->sortDirection())
                ->paginate($request->perPage(), ['*'], 'page', $request->page())
        );
    }

    public function show(Request $request, Email $email): EmailDetailResource
    {
        $user = $request->user();

        abort_unless($email->isVisibleTo($user), 404);

        $email->load([
            'attachments.createdBy:id,name,login',
            'createdBy:id,name,login',
            'parent:id,subject',
            ...self::documentLabel(),
        ])->loadCount('attachments');

        // The transport error can name internal hosts or accounts, so only admins see it.
        // A resent email keeps its failure on record.
        return (new EmailDetailResource($email))->withError(
            $user->isAdmin() && in_array($email->status, [EmailStatus::Failed, EmailStatus::Resend], true)
        );
    }

    public function store(EmailStoreRequest $request): JsonResponse
    {
        $email = $this->emails->send(
            subject: $request->validated('subject'),
            body: $request->validated('body'),
            to: $request->validated('to'),
            bcc: $request->validated('bcc') ?? [],
            sender: $request->user(),
            attachments: $request->file('attachments', []) ?? [],
            document: $this->resolveDocument($request),
            attachDocumentPdf: $request->boolean('attach_document_pdf', true),
            parent: $this->resolveParent($request),
            resend: $request->boolean('resend'),
        );

        $email->load(['parent:id,subject', ...self::documentLabel()])->loadCount('attachments');

        return (new EmailDetailResource($email))
            ->response()
            ->setStatusCode(201);
    }

    public function draft(EmailDraftRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->emails->draft($this->resolveDocument($request), $request->user()),
        ]);
    }

    public function downloadAttachment(Request $request, Email $email, EmailAttachment $attachment): StreamedResponse
    {
        abort_unless($email->isVisibleTo($request->user()), 404);
        abort_unless($attachment->email_id === $email->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    /**
     * Soft-deleted documents keep their label in the email history.
     *
     * @return array<string, \Closure(MorphTo): MorphTo>
     */
    private static function documentLabel(): array
    {
        return ['documentable' => fn (MorphTo $document) => $document->withTrashed()];
    }

    private function resolveParent(EmailStoreRequest $request): ?Email
    {
        $id = $request->validated('parent_id');

        if ($id === null) {
            return null;
        }

        $parent = Email::query()->findOrFail($id);

        abort_unless($parent->isVisibleTo($request->user()), 404);

        return $parent;
    }

    private function resolveDocument(EmailStoreRequest|EmailDraftRequest $request): ?Model
    {
        $type = $request->validated('documentable_type');
        $id = $request->validated('documentable_id');

        if ($type === null && $id === null) {
            return null;
        }

        $class = Relation::getMorphedModel($type);

        if (! is_string($class)) {
            throw ValidationException::withMessages([
                'documentable_id' => __('The selected document does not exist.'),
            ]);
        }

        /** @var Model|null $document */
        $document = $class::query()->find($id);

        if ($document === null) {
            throw ValidationException::withMessages([
                'documentable_id' => __('The selected document does not exist.'),
            ]);
        }

        abort_unless($document->isVisibleTo($request->user()), 404);

        return $document;
    }
}
