<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Ai\ClaudeLayoutService;
use App\Services\Ai\HtmlLayoutService;
use App\Services\Ai\LayoutGenerator;
use App\Services\Ai\LayoutGeneratorFactory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Use factory to select between JSON and HTML layout generators
        $this->app->singleton(LayoutGeneratorFactory::class, fn ($app) => new LayoutGeneratorFactory($app));
        $this->app->bind(LayoutGenerator::class, function ($app) {
            return $app->make(LayoutGeneratorFactory::class)->make();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('admin', fn (User $user): bool => $user->isAdmin());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
