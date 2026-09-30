<?php

namespace App\Http\Controllers;

use App\Enums\Language;
use App\Http\Requests\PermissionAssignRequest;
use App\Http\Requests\PermissionIndexRequest;
use App\Http\Requests\PermissionProfileAttachRequest;
use App\Http\Requests\PermissionUserAttachRequest;
use App\Http\Resources\PermissionDetailResource;
use App\Http\Resources\PermissionListResource;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PermissionController extends Controller
{
    public function __construct(private PermissionService $permissions) {}

    public function index(PermissionIndexRequest $request): AnonymousResourceCollection
    {
        $language = $this->language($request);

        $permissions = Permission::query()
            ->with('group')
            ->leftJoin('permission_groups', 'permission_groups.id', '=', 'permissions.permission_group_id')
            ->select('permissions.*')
            ->withCount('users')
            ->applyFilters($request->filters(), $language)
            ->applySort($request->sortColumn(), $request->sortDirection(), $language)
            ->paginate($request->perPage(), ['*'], 'page', $request->page());

        return PermissionListResource::collection($permissions);
    }

    public function assign(PermissionAssignRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->permissions->assign(
            $data['permission_ids'],
            $data['user_ids'],
            $data['profile_ids'],
            $data['mode'],
        );

        return response()->json(['message' => __('Permissions assigned.')]);
    }

    public function show(Permission $permission): PermissionDetailResource
    {
        return new PermissionDetailResource($this->loadDetail($permission));
    }

    public function attachUser(PermissionUserAttachRequest $request, Permission $permission): PermissionDetailResource
    {
        $user = User::query()->findOrFail($request->validated('user_id'));
        $this->permissions->attachUser($permission, $user);

        return new PermissionDetailResource($this->loadDetail($permission));
    }

    public function detachUser(Permission $permission, User $user): PermissionDetailResource
    {
        $this->permissions->detachUser($permission, $user);

        return new PermissionDetailResource($this->loadDetail($permission));
    }

    public function attachProfile(PermissionProfileAttachRequest $request, Permission $permission): PermissionDetailResource
    {
        $profile = Profile::query()->findOrFail($request->validated('profile_id'));
        $this->permissions->attachProfile($permission, $profile);

        return new PermissionDetailResource($this->loadDetail($permission));
    }

    public function detachProfile(Permission $permission, Profile $profile): PermissionDetailResource
    {
        $this->permissions->detachProfile($permission, $profile);

        return new PermissionDetailResource($this->loadDetail($permission));
    }

    private function loadDetail(Permission $permission): Permission
    {
        $permission->load([
            'group',
            'users' => fn ($query) => $query->orderBy('name'),
            'profiles' => fn ($query) => $query->orderBy('name'),
            'routes' => fn ($query) => $query->orderBy('method')->orderBy('uri'),
        ]);
        $permission->loadCount('users');

        return $permission;
    }

    private function language(Request $request): Language
    {
        return $request->user()?->language ?? Language::English;
    }
}
