<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyRequest;
use App\Http\Requests\UserCatalogIndexRequest;
use App\Http\Requests\UserConfigRequest;
use App\Http\Requests\UserImageStoreRequest;
use App\Http\Requests\UserIndexRequest;
use App\Http\Requests\UserPasswordUpdateRequest;
use App\Http\Requests\UserPermissionsSyncRequest;
use App\Http\Requests\UserStoreRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Http\Resources\UserCatalogResource;
use App\Http\Resources\UserDetailResource;
use App\Http\Resources\UserListResource;
use App\Models\User;
use App\Services\EmailHtmlSanitizer;
use App\Services\EmailSignatureTemplate;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(
        private UserService $users,
        private EmailHtmlSanitizer $html,
        private EmailSignatureTemplate $signatures,
    ) {}

    public function catalog(UserCatalogIndexRequest $request): AnonymousResourceCollection
    {
        return UserCatalogResource::collection(
            User::query()
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->applyFilters($request->filters())
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
        );
    }

    public function index(UserIndexRequest $request): AnonymousResourceCollection
    {
        $users = User::query()
            ->with(['address.country', 'address.state', 'company:id,name'])
            ->applyFilters($request->filters())
            ->applySort($request->sortColumn(), $request->sortDirection())
            ->paginate($request->perPage(), ['*'], 'page', $request->page());

        return UserListResource::collection($users);
    }

    public function logins(): JsonResponse
    {
        $logins = User::query()
            ->orderBy('login')
            ->pluck('login');

        return response()->json(['data' => $logins]);
    }

    public function show(User $user): UserDetailResource
    {
        return new UserDetailResource($this->loadDetail($user));
    }

    public function store(UserStoreRequest $request): JsonResponse
    {
        $user = $this->users->store($request->validated(), $request->user());

        return (new UserDetailResource($this->loadDetail($user)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UserUpdateRequest $request, User $user): UserDetailResource
    {
        $user = $this->users->update($user, $request->validated(), $request->user());

        return new UserDetailResource($this->loadDetail($user));
    }

    public function destroy(DestroyRequest $request, User $user): JsonResponse
    {
        $this->users->destroy($user, $request->user(), $request->validated('reason'));

        return response()->json(['message' => __('Deleted.')]);
    }

    public function storeImage(UserImageStoreRequest $request, User $user): UserDetailResource
    {
        $user = $this->users->storeImage($user, $request->file('image'), $request->user());

        return new UserDetailResource($this->loadDetail($user));
    }

    public function destroyImage(Request $request, User $user): UserDetailResource
    {
        $user = $this->users->deleteImage($user, $request->user());

        return new UserDetailResource($this->loadDetail($user));
    }

    public function updateConfig(UserConfigRequest $request, User $user): UserDetailResource
    {
        $attributes = $request->safe()->only(UserConfigRequest::ALLOWED);

        if (array_key_exists('email_signature', $attributes)) {
            $raw = $attributes['email_signature'];
            $attributes['email_signature'] = $this->html->cleanOrNull($raw === null ? null : (string) $raw);
        }

        $user->update($attributes);

        return new UserDetailResource($this->loadDetail($user));
    }

    public function defaultEmailSignature(User $user): JsonResponse
    {
        return response()->json([
            'data' => [
                'email_signature' => $this->signatures->render($user),
            ],
        ]);
    }

    public function updatePassword(UserPasswordUpdateRequest $request, User $user): UserDetailResource
    {
        $user = $this->users->updatePassword($user, $request->validated('new_password'), $request->user());

        return new UserDetailResource($this->loadDetail($user));
    }

    public function syncPermissions(UserPermissionsSyncRequest $request, User $user): UserDetailResource
    {
        $user->permissions()->sync($request->validated('permission_ids'));

        return new UserDetailResource($this->loadDetail($user));
    }

    private function loadDetail(User $user): User
    {
        $user->load(['address.country', 'address.state', 'company', 'profiles', 'permissions']);

        return $user;
    }
}
