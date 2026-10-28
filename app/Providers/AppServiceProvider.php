<?php

namespace App\Providers;

use App\Services\Llm\AnthropicLlmClient;
use App\Services\Llm\LlmClient;
use App\Services\Llm\OpenAiLlmClient;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LlmClient::class, function (): LlmClient {
            $driver = config('llm.driver');
            $config = config("llm.providers.{$driver}");
            $timeout = (int) config('llm.timeout');

            return match ($driver) {
                'anthropic' => new AnthropicLlmClient($config, $timeout),
                'openai' => new OpenAiLlmClient($config, $timeout),
                'gemini' => new OpenAiLlmClient($config, $timeout, 'gemini'),
                default => throw new InvalidArgumentException("Unsupported LLM_DRIVER [{$driver}]."),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
            if (! $isValid) {
                return false;
            }

            $idleHours = $accessToken->name === 'remember' ? 12 : 1;
            $lastActive = $accessToken->last_used_at ?? $accessToken->created_at;

            return $lastActive->gt(now()->subHours($idleHours));
        });
    }
}
