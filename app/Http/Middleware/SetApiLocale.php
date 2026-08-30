<?php

namespace App\Http\Middleware;

use App\Enums\Language;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $language = $request->user('sanctum')?->language;
        $locale = $language instanceof Language ? $language->locale() : 'en';

        app()->setLocale($locale);

        return $next($request);
    }
}
