<?php

use App\Http\Middleware\CheckApiPermission;
use App\Http\Middleware\SetApiLocale;
use App\Services\Llm\LlmException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            SetApiLocale::class,
        ]);
        $middleware->alias([
            'permission' => CheckApiPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (LlmException $exception) => response()->json(
            ['message' => __('The AI service is not available right now.')],
            503
        ));
    })->create();
