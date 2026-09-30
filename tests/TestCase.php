<?php

namespace Tests;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function grantPermission(User $user, string ...$slugs): void
    {
        $ids = Permission::query()->whereIn('slug', $slugs)->pluck('id');
        $user->permissions()->syncWithoutDetaching($ids->all());
    }
}
