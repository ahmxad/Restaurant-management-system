<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\Cart;
use App\Services\OpeningSchedule;
use Carbon\CarbonImmutable;
use Closure;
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
        Gate::define('manage-content', $this->allow(Role::Owner, Role::Manager));

        // Every order, with its guest's contact details.
        Gate::define('manage-orders', $this->allow(Role::Owner, Role::Manager, Role::Cashier));

        // The point of sale.
        Gate::define('use-pos', $this->allow(Role::Owner, Role::Manager, Role::Cashier));

        // What costs the restaurant money: discounts, cancellations and refunds.
        Gate::define('approve-exceptions', $this->allow(Role::Owner, Role::Manager));

        // Tables, their codes and reservations.
        Gate::define('manage-floor', $this->allow(Role::Owner, Role::Manager, Role::FrontDesk));

        // Delivery areas and who delivers what.
        Gate::define('manage-deliveries', $this->allow(Role::Owner, Role::Manager));

        // The rider's own list. OrderPolicy decides about each order.
        Gate::define('deliver-orders', $this->allow(Role::Delivery));

        // The kitchen board, which shows no contact details.
        Gate::define('work-kitchen', $this->allow(Role::Owner, Role::Manager, Role::Kitchen));

        // Ingredients, recipes, suppliers and purchase orders.
        Gate::define('manage-inventory', $this->allow(Role::Owner, Role::Manager, Role::Inventory));

        // Guests, what they ordered and their points.
        Gate::define('view-customers', $this->allow(Role::Owner, Role::Manager));

        // Discount codes.
        Gate::define('manage-coupons', $this->allow(Role::Owner, Role::Manager));

        // Expenses and reports.
        Gate::define('view-finance', $this->allow(Role::Owner, Role::Manager));

        // Staff accounts and attendance.
        Gate::define('manage-staff', $this->allow(Role::Owner));

        // Restaurant identity, currency and timezone.
        Gate::define('manage-settings', $this->allow(Role::Owner));
    }

    private function allow(Role ...$roles): Closure
    {
        return fn (User $user): bool => $user->is_active && in_array($user->role, $roles, true);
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
