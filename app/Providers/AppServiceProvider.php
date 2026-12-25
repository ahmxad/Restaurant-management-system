<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\Cart;
use App\Services\OpeningSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(RestaurantSettings::class, fn () => RestaurantSettings::current());
        $this->app->scoped(OpeningSchedule::class);
        $this->app->scoped(Cart::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();

        RateLimiter::for('tracking', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
    }

    /**
     * Map roles to abilities. Accounts without a role can do nothing.
     */
    private function configureGates(): void
    {
        // The menu, opening hours, closures and questions.
        Gate::define('manage-content', fn (User $user): bool => in_array($user->role, [Role::Owner, Role::Manager], true));

        // Every order, with its guest's contact details.
        Gate::define('manage-orders', fn (User $user): bool => in_array($user->role, [Role::Owner, Role::Manager], true));

        // The kitchen board, which shows no contact details.
        Gate::define('work-kitchen', fn (User $user): bool => in_array($user->role, [Role::Owner, Role::Manager, Role::Kitchen], true));

        // Restaurant identity, currency and timezone.
        Gate::define('manage-settings', fn (User $user): bool => $user->role === Role::Owner);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Outside production, a forgotten eager load fails loudly instead of causing N+1 queries.
        Model::preventLazyLoading(! app()->isProduction());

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
