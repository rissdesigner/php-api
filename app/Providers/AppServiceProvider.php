<?php

namespace App\Providers;

use App\Enums\EmailDocumentType;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\Event;
use App\Observers\RagSourceObserver;
use App\Services\Llm\AnthropicLlmClient;
use App\Services\Llm\EmbeddingClient;
use App\Services\Llm\LlmClient;
use App\Services\Llm\OpenAiEmbeddingClient;
use App\Services\Llm\OpenAiLlmClient;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Route;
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

        $this->app->bind(EmbeddingClient::class, fn (): EmbeddingClient => new OpenAiEmbeddingClient(
            config('rag.embeddings'),
            (int) config('llm.timeout'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Short aliases for documents an email can reference. Not enforced: Sanctum stores the full class on tokenable.
        Relation::morphMap(EmailDocumentType::morphMap());

        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
            if (! $isValid) {
                return false;
            }

            $idleHours = $accessToken->name === 'remember' ? 12 : 1;
            $lastActive = $accessToken->last_used_at ?? $accessToken->created_at;

            return $lastActive->gt(now()->subHours($idleHours));
        });

        // PostgreSQL fails when an integer id is compared with text, so non-numeric ids get a 404 before reaching the query.
        Route::patterns(array_fill_keys([
            'attachment', 'contact', 'conversation', 'email', 'event', 'invoice', 'log', 'opportunity', 'payment', 'permission',
            'profile', 'quote', 'sale', 'salesGoal', 'salesGoalPayment', 'status', 'user',
        ], '[0-9]+'));

        foreach ([Contact::class, ContactLog::class, ContactLogAttachment::class, Event::class] as $model) {
            $model::observe(RagSourceObserver::class);
        }

        $this->registerUnaccentLike();
    }

    /**
     * Case and accent insensitive LIKE, as MySQL's utf8mb4_unicode_ci compared. Requires the unaccent extension.
     */
    private function registerUnaccentLike(): void
    {
        Builder::macro('whereLikeUnaccent', function (string $column, string $value, string $boolean = 'and'): Builder {
            /** @var Builder $this */
            return $this->whereRaw(
                'unaccent('.$this->getGrammar()->wrap($column).'::text) ilike unaccent(?)',
                [$value],
                $boolean
            );
        });

        Builder::macro('orWhereLikeUnaccent', function (string $column, string $value): Builder {
            /** @var Builder $this */
            return $this->whereLikeUnaccent($column, $value, 'or');
        });
    }
}
