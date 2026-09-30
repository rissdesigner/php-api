<?php

namespace App\Http\Controllers;

use App\Enums\LogReaction;
use App\Enums\LogVisibility;
use App\Http\Requests\UserLogAttachmentStoreRequest;
use App\Http\Requests\UserLogIndexRequest;
use App\Http\Requests\UserLogReactionIndexRequest;
use App\Http\Requests\UserLogReactionStoreRequest;
use App\Http\Requests\UserLogStoreRequest;
use App\Http\Requests\UserLogUpdateRequest;
use App\Http\Resources\LogReactionUserResource;
use App\Http\Resources\UserLogDetailResource;
use App\Http\Resources\UserLogListResource;
use App\Models\User;
use App\Models\UserLog;
use App\Models\UserLogAttachment;
use App\Services\UserLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserLogController extends Controller
{
    public function __construct(private UserLogService $logs) {}

    public function index(UserLogIndexRequest $request, User $user): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();

        return UserLogListResource::collection(
            UserLog::query()
                ->where('user_id', $user->id)
                ->visibleTo($actor)
                ->with([
                    'createdBy:id,name,login',
                    'updatedBy:id,name,login',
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

    public function show(Request $request, User $user, UserLog $log): UserLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);

        return new UserLogDetailResource($this->loadDetail($log, $actor));
    }

    public function store(UserLogStoreRequest $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $log = $this->logs->store($user, $request->validated(), $actor);

        return (new UserLogDetailResource($this->loadDetail($log, $actor)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UserLogUpdateRequest $request, User $user, UserLog $log): UserLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);
        $this->ensureEditable($log, $actor, 'POST_USER_ID_LOG');

        $log = $this->logs->update($log, $request->validated(), $actor);

        return new UserLogDetailResource($this->loadDetail($log, $actor));
    }

    public function destroy(Request $request, User $user, UserLog $log): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);
        $this->ensureEditable($log, $actor, 'DELETE_USER_ID_LOG_ID');

        $this->logs->destroy($log, $actor);

        return response()->json(['message' => __('Deleted.')]);
    }

    public function storeAttachment(
        UserLogAttachmentStoreRequest $request,
        User $user,
        UserLog $log
    ): UserLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->storeAttachment($log, $request->file('file'));

        return new UserLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function destroyAttachment(
        Request $request,
        User $user,
        UserLog $log,
        UserLogAttachment $attachment
    ): UserLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);
        abort_if($attachment->user_log_id !== $log->id, 404);

        $this->logs->destroyAttachment($attachment);

        return new UserLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function storeReaction(
        UserLogReactionStoreRequest $request,
        User $user,
        UserLog $log
    ): UserLogDetailResource {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->upsertReaction($log, $actor, $request->enum('reaction', LogReaction::class));

        return new UserLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function destroyReaction(Request $request, User $user, UserLog $log): UserLogDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);

        $this->logs->removeReaction($log, $actor);

        return new UserLogDetailResource($this->loadDetail($log->fresh(), $actor));
    }

    public function indexReactions(
        UserLogReactionIndexRequest $request,
        User $user,
        UserLog $log
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        $this->ensureBelongsToUser($user, $log);
        $this->ensureVisible($log, $actor);

        $query = $log->reactions()->with('user:id,name,login');

        if ($reaction = $request->reactionFilter()) {
            $query->where('reaction', $reaction);
        }

        return LogReactionUserResource::collection($query->get());
    }

    private function loadDetail(UserLog $log, User $actor): UserLog
    {
        unset($actor);

        return $log->load([
            'createdBy:id,name,login',
            'updatedBy:id,name,login',
            'attachments',
            'reactions.user:id,name,login',
        ])->loadCount([
            'reactions as likes_count' => fn ($query) => $query->where('reaction', 'like'),
            'reactions as dislikes_count' => fn ($query) => $query->where('reaction', 'dislike'),
        ]);
    }

    private function ensureBelongsToUser(User $user, UserLog $log): void
    {
        abort_if($log->user_id !== $user->id, 404);
    }

    private function ensureVisible(UserLog $log, User $actor): void
    {
        if ($log->type === LogVisibility::Private && $log->created_by !== $actor->id) {
            abort(404);
        }
    }

    private function ensureEditable(UserLog $log, User $actor, string $slug): void
    {
        if ($log->created_by === $actor->id || $actor->hasPermission($slug)) {
            return;
        }

        abort(403, __('Forbidden.'));
    }
}
