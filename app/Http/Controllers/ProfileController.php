<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileIndexRequest;
use App\Http\Requests\ProfileStoreRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Requests\ProfileUserAttachRequest;
use App\Http\Resources\ProfileDetailResource;
use App\Http\Resources\ProfileListResource;
use App\Models\Profile;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProfileController extends Controller
{
    public function __construct(private ProfileService $profiles) {}

    public function index(ProfileIndexRequest $request): AnonymousResourceCollection
    {
        $profiles = Profile::query()
            ->withCount('users')
            ->applyFilters($request->filters())
            ->applySort($request->sortColumn(), $request->sortDirection())
            ->paginate($request->perPage(), ['*'], 'page', $request->page());

        return ProfileListResource::collection($profiles);
    }

    public function show(Profile $profile): ProfileDetailResource
    {
        return new ProfileDetailResource($this->loadDetail($profile));
    }

    public function store(ProfileStoreRequest $request): JsonResponse
    {
        $profile = $this->profiles->store($request->validated());

        return (new ProfileDetailResource($this->loadDetail($profile)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(ProfileUpdateRequest $request, Profile $profile): ProfileDetailResource
    {
        $profile = $this->profiles->update($profile, $request->validated());

        return new ProfileDetailResource($this->loadDetail($profile));
    }

    public function destroy(Profile $profile): JsonResponse
    {
        $this->profiles->destroy($profile);

        return response()->json(['message' => __('Deleted.')]);
    }

    public function attachUsers(ProfileUserAttachRequest $request, Profile $profile): ProfileDetailResource
    {
        $this->profiles->attachUsers($profile, $request->validated('user_ids'));

        return new ProfileDetailResource($this->loadDetail($profile));
    }

    public function detachUser(Profile $profile, User $user): ProfileDetailResource
    {
        $this->profiles->detachUser($profile, $user);

        return new ProfileDetailResource($this->loadDetail($profile));
    }

    private function loadDetail(Profile $profile): Profile
    {
        $profile->load([
            'permissions',
            'users' => fn ($query) => $query->orderBy('name'),
        ]);
        $profile->loadCount('users');

        return $profile;
    }
}
