<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class PermissionDetailResource extends PermissionListResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'updated_at' => $this->updated_at,
            'users' => PermissionAssignedUserResource::collection($this->whenLoaded('users')),
            'profiles' => PermissionAssignedProfileResource::collection($this->whenLoaded('profiles')),
            'routes' => PermissionRouteResource::collection($this->whenLoaded('routes')),
        ]);
    }
}
