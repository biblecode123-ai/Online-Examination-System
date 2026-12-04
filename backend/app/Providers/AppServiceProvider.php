<?php

namespace App\Providers;

use App\Models\Topic;
use App\Models\Question;
use App\Models\Department;
use App\Observers\TopicObserver;
use App\Observers\QuestionObserver;
use App\Observers\DepartmentObserver;
use App\Services\AI\AIProviderInterface;
use App\Services\AI\OpenAIService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(AIProviderInterface::class, OpenAIService::class);

        // 🔒 PRODUCTION SAFETY: Force APP_DEBUG=false in production (hard fail)
        // This runs before config is consumed, preventing debug output entirely
        if ($this->app->environment('production') && config('app.debug')) {
            throw new \RuntimeException(
                'APP_DEBUG is enabled in production. This is a security risk. ' .
                'Set APP_DEBUG=false in your .env file immediately.'
            );
        }
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191);

        // Log lazy loading violations in non-production instead of throwing exceptions
        if (! $this->app->isProduction()) {
            Model::preventLazyLoading(false);
            Model::handleLazyLoadingViolationUsing(function ($class, $relation) {
                Log::warning("Lazy loading detected: {$class}->{$relation}");
            });
        }

        // Register observers to enforce database relationship constraints
        Topic::observe(TopicObserver::class);
        Question::observe(QuestionObserver::class);

        // A department must always carry an exam category — enforced for every
        // writer (API, seeders, tinker, imports).
        Department::observe(DepartmentObserver::class);
    }
}
