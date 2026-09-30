<?php

namespace App\Http\Middleware;

use App\Models\PermissionRoute;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckApiPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($route === null) {
            return $next($request);
        }

        $uri = preg_replace('#^api/#', '', $route->uri()) ?? $route->uri();
        $mapped = PermissionRoute::query()
            ->where('method', strtoupper($request->method()))
            ->where('uri', $uri)
            ->with('permission')
            ->get();

        if ($mapped->isEmpty()) {
            return $next($request);
        }

        foreach ($mapped as $route) {
            if ($this->isActingOnSelf($request, $route)) {
                return $next($request);
            }
        }

        /** @var User|null $user */
        $user = $request->user();

        foreach ($mapped as $route) {
            if ($user?->hasPermission($route->permission->slug)) {
                return $next($request);
            }
        }

        abort(403, __('This action is unauthorized.'));
    }

    private function isActingOnSelf(Request $request, PermissionRoute $mapped): bool
    {
        if (! $mapped->skip_if_self) {
            return false;
        }

        $bound = $request->route('user');

        return $bound instanceof User && $request->user()?->id === $bound->id;
    }
}
