# Learning Laravel from Rails

Each concept is added when the project first uses it. File paths point to real code in this repository.

## Quick map

| Rails | Laravel | Here |
| --- | --- | --- |
| Bundler, `Gemfile` | Composer, `composer.json` | `composer.json` |
| `bin/rails` | `php artisan` | `artisan` |
| `config/routes.rb` | Route files | `routes/web.php` |
| ERB | Blade | `resources/views` |
| Active Record | Eloquent | `app/Models` |
| Hotwire (Turbo and Stimulus) | Livewire | `resources/views/pages` |
| Devise | Fortify | `config/fortify.php` |
| `has_secure_password` | `hashed` cast | `app/Models/User.php` |
| Initializers | Service providers | `app/Providers` |
| RSpec | Pest | `tests` |
| FactoryBot | Model factories | `database/factories` |
| RuboCop | Pint | `pint.json` |
| Rails credentials, dotenv | `.env` | `.env.example` |
| `rails console` | `php artisan tinker` | |

## PHP in one minute

- Variables start with `$`, and `->` calls a method on an object (Ruby's `.`).
- `::` calls something on the class itself, such as `User::query()`.
- `=>` separates keys and values in arrays; `fn ($x) => $x * 2` is a short closure.
- `use App\Models\User;` imports a class. Rails autoloads constants by name; PHP needs the import, and Composer finds the file.
- `#[Fillable([...])]` is an attribute: metadata attached to a class.

## Artisan

Laravel's `bin/rails`. `php artisan list` shows every command.

| Rails | Artisan |
| --- | --- |
| `rails g model Dish` | `php artisan make:model Dish` |
| `rails db:migrate` | `php artisan migrate` |
| `rails db:rollback` | `php artisan migrate:rollback` |
| `rails routes` | `php artisan route:list` |

## Migrations

Same idea as Rails, with explicit `up()` and `down()` methods instead of a reversible `change`. See `database/migrations`.

One real difference: there is no `schema.rb` listing columns. The migrations are the source of truth, so use `php artisan db:table users` to inspect a table.

## Models and Eloquent

Eloquent follows the Active Record pattern, like Rails. `app/Models/User.php` shows three differences:

- **Columns are not declared.** Eloquent reads them at runtime, as Rails does. The `@property` comments only help editors and static analysis.
- **Mass assignment is guarded on the model.** `#[Fillable]` lists what may be set in bulk. Rails does this in the controller with strong parameters.
- **Casts** convert column values. `'password' => 'hashed'` hashes on assignment.

Traits (`use HasFactory, Notifiable;`) work like Ruby's `include SomeModule`.

## Routing and middleware

```php
Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});
```

Middleware wraps a request, like Rack middleware, but it is attached to individual routes. It often does the job of `before_action :authenticate_user!`. `route('dashboard')` is the equivalent of `dashboard_path`.

## Blade

Laravel's ERB. `{{ $name }}` prints escaped output, and `{!! $html !!}` prints raw output, so avoid it with user input. `@if` and `@foreach` are directives. `<x-app-logo />` renders a component from `resources/views/components`, similar to a ViewComponent.

### Layouts, props and slots

- `<x-layouts::public>` wraps a page. Its `{{ $slot }}` is Rails' `yield`.
- `@props(['variant' => 'primary'])` declares a component's inputs and defaults, like React props.
- `$attributes->class([...])` merges the caller's classes with the component's own, so `<x-site.button class="mt-4">` works.
- A colon passes PHP instead of text: `:name="$photo"`. `:$links` is short for `:links="$links"`.

## Models and relationships

- `hasMany`, `belongsTo` and `belongsToMany` work like Rails. The method returns a query, the property returns the records: `$item->variants()` against `$item->variants`.
- `#[Scope] protected function visible(Builder $query)` is Rails' `scope :visible`. Call it as `MenuItem::query()->visible()`.
- `casts()` converts columns. `SpiceLevel::class` turns a number into a PHP enum, like a Rails `enum` with its own methods.
- `with(['variants', 'schedules'])` is `includes`. `Model::preventLazyLoading()` raises an error on a forgotten one, like `strict_loading`.
- A PHP trait such as `HasWeeklyWindow` is a Rails concern.

## Seeders

`database/seeders` is `db/seeds.rb` split into classes. `php artisan db:seed` runs `DatabaseSeeder`, which calls the others. Ours can run twice safely, and it creates the test account only in the local environment.

## Livewire

The menu page is a Livewire component. Public properties are its state, like React's `useState` kept on the server.

- `wire:model.live` sends a change to the server and re-renders the component.
- `#[Url]` keeps a property in the address, so a filtered menu can be shared.
- `#[Computed]` memoizes a method for one request.
- `#[Locked]` stops the browser from changing a property. All other public properties are user input.


A Livewire component is a PHP class with a template. Public properties are its state and public methods are its actions. The browser calls a method, the server runs it, and only the changed HTML is updated.

If you know React: it feels like `useState` and event handlers, but the state lives on the server. If you know Hotwire: it is like Turbo Streams without writing the streams yourself.

The files with `⚡` in `resources/views/pages/settings` are single-file components: PHP at the top, Blade below.

**Security note:** the browser can call any public method and change public properties. Treat them like controller params: validate and authorize every time.

## Service providers and dependency injection

Providers run when the application boots, like Rails initializers. `app/Providers/AppServiceProvider.php` sets project-wide defaults.

Laravel also has a container that builds objects for you. Type-hint a class in a constructor or method and Laravel passes an instance. Rails has no direct equivalent; you would usually call `SomeService.new` yourself.

`AppServiceProvider` binds `RestaurantSettings` with `scoped()`: one shared object per request, like memoizing `@settings ||= Settings.first` in Rails' `Current`. Views ask for it with `@inject`.

## Facades

`DB::connection()` looks like a static call, but a facade forwards it to an object from the container. That is why tests can replace it.

## Fortify and rate limiting

Fortify provides authentication routes and logic, like Devise, but this project owns the views. `app/Providers/FortifyServiceProvider.php` connects them and limits login attempts. `RateLimiter` does the job of the `rack-attack` gem.

## Actions

Classes in `app/Actions` do one job, such as `CreateNewUser`. They match Rails service objects. Business rules will live here, not in Livewire components.

## Configuration

`.env` holds secrets and per-machine values. Files in `config/` read them with `env()`. Application code reads `config('app.name')`, never `env()` directly, because production caches the configuration.

`.env.testing` replaces `.env` during tests, similar to the `test` section of `database.yml`.

## Queues

`composer dev` also runs a queue worker. Queued jobs are like Active Job, stored here in the `jobs` table (similar to Solid Queue). The only jobs so far are broadcasts.

## Testing with Pest

```php
test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});
```

Close to RSpec: `test()` or `it()` and `expect(...)->toBe(...)`. The `RefreshDatabase` trait migrates the test database once and rolls back each test in a transaction, like `use_transactional_fixtures`.

## Gates and authorization

`Gate::define('manage-content', fn (User $user) => ...)` in `AppServiceProvider` names a permission, like an ability in CanCanCan. It is checked in three places:

- The route: `->middleware('can:manage-content')`.
- The component: `$this->authorize('manage-content')` in `boot()`, which Livewire runs on every request, like a `before_action`.
- The view: `@can('manage-content')` hides links. This is only cosmetic.

A **policy** is a class of rules about one record, like a Pundit policy. The project adds one when a rule depends on the record, such as a driver who sees only their own deliveries.

## Traits in Livewire forms

`app/Concerns/EditsPricedRows.php` adds properties and actions to any form that edits names with prices. It works like a Rails concern included in a controller, but it carries state too. Livewire also calls hooks by name: `updatedImage()` runs when the `image` property changes.

## Validation

`$this->validate([...])` takes an array of rules per field and returns only the validated data, so it does the job of strong parameters and model validations together. `rows.*.price` applies a rule to every row of a list. Eloquent models have no `validates`, so the database constraints are the last line of defence.

## File uploads

`WithFileUploads` sends a chosen file to a temporary folder before the form is saved. `ImageStore` then writes the final files with `Storage::disk('public')`. Storage disks play the part of Active Storage services, but there is no attachments table: the path is an ordinary column.

## Transactions and row locks

`DB::transaction(fn () => ...)` is `ActiveRecord::Base.transaction`, and `lockForUpdate()` is `.lock`. `SaveMenuItem` uses both, so two managers who save the same dish cannot mix their sizes.

`PlaceOrder` has no row to lock, because the order does not exist yet. It relies on a unique index and catches `UniqueConstraintViolationException`, which is `ActiveRecord::RecordNotUnique`. This is the safe version of `find_or_create_by`.

## Session

`session('cart.lines')` reads and `session(['cart.lines' => ...])` writes, like Rails' `session[:cart]`. Dots reach into nested arrays. The data is stored in the `sessions` table, and the browser only gets a cookie with the ID. `Cart` is the only class that touches these keys.

## Events between components

`$this->dispatch('cart-updated', count: 2)` sends a browser event. The header listens with Alpine's `x-on:cart-updated.window`, so the count changes without a reload. Stimulus does the same with `dispatch` and `data-action`.

**Watch out:** a Livewire component already has its own `$slots` property. A computed property with that name is silently hidden, so pick another one.

`ChangeOrderStatus` locks the order and then reads its status again. The copy a page loaded may be old.

## State machines with enums

Rails projects often use the `aasm` or `state_machines` gem. Here the `OrderStatus` enum answers `forward()` and `canBecome()`, and one action applies the change. PHP's `match` must cover every case, so Larastan complains when a new status is forgotten.

## Named rate limiters

`RateLimiter::for('tracking', ...)` in `AppServiceProvider` defines a limit, and `throttle:tracking` puts it on a route. In Rails this is `rate_limit to: 30, within: 1.minute` in a controller.

## Console commands

Classes in `app/Console/Commands` are found automatically and run with `php artisan`, like Rake tasks. `CreateOwner` asks its questions with `ask()` and `secret()`.

## Broadcasting, Reverb and Echo

This is Laravel's Action Cable:

| Laravel | Rails |
| --- | --- |
| Reverb, the WebSocket server (`php artisan reverb:start`) | The Action Cable server |
| Echo, the browser library | `@rails/actioncable` |
| `routes/channels.php` | `subscribed` with `reject` in a channel class |
| An event that implements `ShouldBroadcast` | `broadcast_refresh_to` in Turbo |

`OrdersChanged::dispatch()` puts a job on the queue, and the worker sends it to Reverb. `ShouldDispatchAfterCommit` waits for the commit, like `after_commit`. `ShouldRescue` logs a failure instead of throwing it.

A Livewire method listens with `#[On('echo-private:orders,OrdersChanged')]`. The board's method is empty, because every call renders the component again. This is the idea of Turbo's page refresh: send "something changed", not the change.

**Watch out:** the worker and Reverb are long-running processes that keep old code in memory. Restart them after a deployment with `queue:restart` and `reverb:restart`.

## Polling

`wire:poll.15s` calls the component every 15 seconds, like a Turbo Frame that a Stimulus timer reloads. `keep-alive` keeps the pace when the tab is in the background.

## Policies

A gate answers "may this role do it?". A policy answers "may this person do it to this record?", like Pundit. `OrderPolicy::deliver($user, $order)` is found by the model's name and called with `$this->authorize('deliver', $order)`.

## Shared and exclusive locks

`sharedLock()` is `SELECT ... FOR SHARE`, in Rails `lock('FOR SHARE')`. Many payments can hold it together, but closing the till with `lockForUpdate()` waits for all of them. That is a reader and writer lock in the database.

## Exclusion constraints

A unique index compares for equality. PostgreSQL's exclusion constraint compares with any operator, here "overlaps". It refuses two reservations of one table at the same time, whatever the PHP code does. Laravel has no helper for it, so the migration runs plain SQL with `DB::statement()`, like `execute` in a Rails migration.

## Many-to-many with extra columns

`belongsToMany(...)->withPivot('quantity')` is `has_many :through` without a join model. The extra column is at `$ingredient->pivot->quantity`, and `sync([...])` makes the join rows match an array.

## createOrFirst

`Customer::createOrFirst(['phone_key' => ...], [...])` is `create_or_find_by`. It inserts first and reads after a unique violation, so two orders at once cannot make two customers.

## Middleware

`SignOutInactiveUsers` wraps every web request, like a `before_action` in `ApplicationController` or a Rack middleware. It is added in `bootstrap/app.php`.

## The scheduler

`Schedule::command('loyalty:expire')->daily()` in `routes/console.php` replaces the `whenever` gem. The server needs one cron line that runs `php artisan schedule:run` every minute. During development, use `php artisan schedule:work`.

## Reports with the query builder

`toBase()` turns an Eloquent query into a plain one that returns simple objects, like `pluck` or `connection.select_all`. Totals are worked out in SQL. Values always go in as `?` bindings, and Larastan refuses SQL text that was put together from variables.

## Streamed downloads

`response()->streamDownload(...)` sends the CSV while it is written, like `send_data` with an enumerator.

## Calling the application from a command

`site:export` passes `Request::create('/menu')` to the HTTP kernel and saves the answer, like `ActionDispatch::Integration::Session` in a Rake task. One process then answers many requests, so state that normally ends with a request must be cleared by hand. The command calls `forgetScopedInstances()` and `Livewire::flushState()` before each page.
