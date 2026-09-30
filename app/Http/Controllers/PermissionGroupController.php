<?php

namespace App\Http\Controllers;

use App\Http\Resources\PermissionGroupTreeResource;
use App\Models\PermissionGroup;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PermissionGroupController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $groups = PermissionGroup::query()
            ->whereNull('parent_id')
            ->with([
                'permissions',
                'children.permissions',
                'children.children.permissions',
            ])
            ->orderBy('sort_order')
            ->get();

        return PermissionGroupTreeResource::collection($groups);
    }
}
