# Architecture

Sections marked **Built** describe code that exists. Sections marked **Planned** record the agreed design for later phases and are updated when each part is implemented.

## Overview

A modular monolith: one Laravel application, one PostgreSQL database, server-rendered interfaces with Livewire. There are no microservices and no separate frontend application.

```text
Browser ── HTTP ──> Laravel routes ──> Livewire pages / controllers
                                            │
                                            v
                               Actions and services (business rules)
                                            │
                                            v
                                Eloquent models ──> PostgreSQL
```

## Technology choices (Built)

| Area | Choice | Reason |
| --- | --- | --- |
| Framework | Laravel 13 on PHP 8.5 | Current stable release |
| Interface | Livewire 4, Blade, Flux UI free edition | Official starter kit; interactivity without a second application |
| Styling | Tailwind CSS 4, Vite | Shipped with the starter kit |
| Database | PostgreSQL 18 | Strong constraints, row locking, same engine in tests |
| Authentication | Laravel Fortify | Login, password reset, email verification, two-factor, passkeys |
| Real-time updates | Laravel Reverb with Echo | First-party, self-hosted, no paid service |
| Queue, cache, sessions | Database driver | No extra service needed at this size |
| Quality | Pest 5, Pint, Larastan level 7 | Tests, formatting and static analysis |

## Code layout (Built)

| Path | Contents |
| --- | --- |
| `app/Actions` | Single-purpose business operations |
| `app/Concerns` | Traits shared by models, or by Livewire forms |
| `app/Events` | Broadcast events |
| `app/Models` | Eloquent models |
| `app/Providers` | Application bootstrapping, gates, Fortify views and rate limits |
| `app/Services` | Opening schedule and image storage |
| `resources/views/pages` | Full-page Livewire single-file components and auth views; staff screens are in `admin` |
| `resources/views/layouts`, `components` | Shared Blade layouts and components |
| `routes/web.php`, `routes/settings.php` | HTTP routes |
| `routes/channels.php` | Who may listen to a broadcast channel |
| `tests/Feature`, `tests/Unit` | Pest tests |

Policies, listeners, jobs and notifications go in Laravel's default folders when first needed.

## Database (Built)

The framework and authentication tables exist, plus restaurant settings, the menu, opening hours, closures, questions, delivery zones, tables and orders.

| Table | Purpose | Key constraints |
| --- | --- | --- |
| `users` | Staff accounts, including role and two-factor columns | Unique `email`; no role means no staff access |
| `passkeys` | WebAuthn credentials | `user_id` → `users` with cascade delete; unique `credential_id` |
| `restaurant_settings` | Name, logo, contact details, currency, timezone, service notes | One row only, enforced by a unique index on a constant |
| `menu_categories` | Menu sections | Unique slug |
| `menu_items` | Dishes, without a price | Belongs to a category that cannot be deleted while it has dishes; spice level 1 to 3 |
| `menu_item_variants` | Sizes and their prices | Price is an integer and never negative; name unique per dish |
| `add_on_groups`, `add_ons` | Extras with a selection rule | Maximum is never below the minimum |
| `add_on_group_menu_item` | Which dishes offer which groups | One row per pair |
| `menu_item_schedules` | Weekly serving times | No rows means always served |
| `opening_hours` | Weekly hours | A weekday without a row is closed |
| `holiday_closures` | Whole days closed | Ends on or after it starts |
| `faqs` | Questions and answers | |
| `delivery_zones` | Areas with a fee and a minimum order | Unique name; amounts never negative |
| `dining_tables` | Tables guests can order to | Unique name; at least one seat |
| `orders` | Placed orders with copied names and amounts | Unique `token_hash`; total equals subtotal plus fee; delivery needs an area and address, dine-in needs a table |
| `order_status_changes` | History of each order | Only cancellations have a reason, and they must have one |
| `order_items`, `order_item_add_ons` | Copied dishes, sizes, extras and prices | Deleted with the order; links to the menu become null when a dish is deleted |
| `sessions` | Login sessions | Indexed `user_id`, `last_activity` |
| `password_reset_tokens` | Password reset | Primary key `email` |
| `cache`, `cache_locks` | Cache store | |
| `jobs`, `job_batches`, `failed_jobs` | Queue | |

`User` has many passkeys. `Order` has many items and status changes, and an item has many add-ons.

### Databases and access

- `angaar_dev` for development and `angaar_test` for tests, both owned by the `angaar_app` role.
- `angaar_app` is not a superuser and cannot create databases or roles.
- Other roles cannot connect to either database. Local TCP connections need a password (SCRAM).
- `phpunit.xml` forces the test database name, because tests rebuild their schema and must never reach development data.

## Routes (Built)

| Route | Access |
| --- | --- |
| `/` | Public home page |
| `/menu`, `/menu/{category}` | Menu with search and filters (Livewire) |
| `/menu/{category}/{item}` | Dish page |
| `/cart`, `/checkout` | Guest ordering (Livewire) |
| `/order-received` | Confirmation, only for the browser that placed the order |
| `/track/{token}` | Order tracking for anyone with the link; rate limited |
| `/about`, `/gallery`, `/contact`, `/questions`, `/privacy`, `/terms` | Public information pages |
| `/design-system` | Developer reference; returns 404 in production |
| `/login`, password reset, two-factor and passkey routes | Guests, through Fortify |
| `/dashboard` | Signed in with a verified email |
| `/admin/categories`, `/admin/dishes`, `/admin/extras` | Owner and manager: menu |
| `/admin/hours`, `/admin/closures`, `/admin/questions` | Owner and manager: website content |
| `/admin/orders`, `/admin/orders/{order}`, print view | Owner and manager: orders |
| `/admin/kitchen` | Owner, manager and kitchen: cooking board |
| `/admin/settings` | Owner: restaurant details |
| `/settings/profile` | Signed in |
| `/settings/appearance`, `/settings/security` | Signed in and verified; security also asks for the password again |
| `/up` | Health check |

## Restaurant settings (Built)

`RestaurantSettings` is bound as a scoped service, so every view that injects it shares one query per request. With no saved row it falls back to `APP_NAME` and leaves the other details out. The seeder creates the demo restaurant and never overwrites saved values.

## Public menu (Built)

- **Prices** live only on variants. A dish with one size has one variant. A dish without a variant stays hidden, because it has no price.
- **Visibility:** the `visible()` scopes on `MenuCategory` and `MenuItem` decide what guests see. Hidden dishes return 404.
- **Availability:** `MenuItem::availabilityAt()` returns available, sold out or outside its serving times. The cart and POS must use the same method.
- **Time windows:** hours and serving times share `HasWeeklyWindow`. A window that ends at or before its start runs past midnight.
- **Opening state:** `OpeningSchedule` answers whether the restaurant is open, in the restaurant's timezone. A closure cancels the windows that begin on its dates, so a late night before it still finishes.
- **Images** are on the `public` disk and need `php artisan storage:link`. Dish rows and staff lists use `thumbnailUrl()`.
- **Error pages** do not query the database, so they still render when it is down.

## Menu administration (Built)

- **Screens** are Livewire components in `resources/views/pages/admin`. Larastan checks their PHP too.
- **Saving:** `SaveMenuItem` and `SaveAddOnGroup` lock the parent row and write everything in one transaction. `SyncPricedRows` keeps the ID of a renamed variant or extra, so later records can refer to it.
- **Prices** are typed in whole units and converted by `RestaurantSettings::parseMoney()` without floats.
- **Weekly times** for dishes and opening hours share one editor. Overlapping times are refused, including past midnight and from Saturday into Sunday.
- **Order:** `MoveRecord` moves a record one place among its siblings. Buttons, not dragging, so it works with a keyboard.
- **Addresses:** a slug is made once from the name and survives a rename, so links keep working.
- **Uploads:** `ImageStore` accepts JPG, PNG and WebP up to 2 MB, redraws them as WebP in two widths, and deletes the replaced file. Demo photos are never deleted, because records share them.

## Design system (Built)

- **Tokens:** `resources/css/app.css`, in the Tailwind `@theme` block. Coal and parchment are grounds, saffron is the action colour, chilli is for focus and rare emphasis.
- **Grounds:** `ground-coal`, `ground-parchment` and `ground-saffron` set the background, text and focus colours together.
- **Type:** Rakkas for display, Anek Latin for everything else. Both are served locally.
- **Public pages:** `x-layouts::public` with the `x-site.*` components. They have one fixed look.
- **Forms and staff screens:** Flux. It reads the same tokens, and its zinc, red and amber shades are tuned to the brand and to AA contrast. Light and dark modes follow the user.
- **Motion:** one entrance on page load and small hover changes. Reduced motion switches both off.
- **Reference:** `/design-system` shows the tokens, calls to action and Flux components.

Image sources are in [IMAGE_CREDITS.md](IMAGE_CREDITS.md).

## Cart and checkout (Built)

- **Cart:** the session keeps variant IDs, add-on IDs and quantities, never prices. A menu change shows in the cart at once.
- **Pricing:** `OrderPricing` turns those IDs into priced `OrderLine` objects. `OrderLine::problem()` explains why a line cannot be ordered. The POS will use the same classes.
- **Placing:** `PlaceOrder` checks opening hours, time, dishes, area and table again, then writes the order in one transaction.
- **Changed prices:** the server remembers the total it showed. If the total differs when the guest submits, the order is refused and the new total is shown.
- **One order per cart:** each cart has a random key, and the hash of it is unique in `orders`. A repeated or simultaneous submission returns the first order.
- **Times:** `OpeningSchedule::slots()` lists them from the opening hours and closures. Orders store UTC, and an empty time means as soon as possible.
- **Order number:** 1000 plus the ID. It is for speaking aloud and never gives access.

## Security boundaries

**Built:** CSRF protection, hashed passwords, and rate limits on login, two-factor, passkeys, checkout and tracking. In production, destructive database commands are blocked and passwords must be strong.

Public registration is closed. `php artisan owner:create` makes an owner account. Every staff screen checks its gate in the route and again in the component on every request, so losing a role takes effect at once. `role` is not mass assignable.

**Planned:** gates or policies on every later staff action, random tokens for QR links, and rate limits on public forms.

## Roles

**Built:** the `Role` enum, one role per account, and four gates in `AppServiceProvider`.

| Gate | Allows | Roles |
| --- | --- | --- |
| `manage-content` | Menu, opening hours, closures, questions | Owner, manager |
| `manage-orders` | Every order, with contact details | Owner, manager |
| `work-kitchen` | Kitchen board, without contact details | Owner, manager, kitchen |
| `manage-settings` | Restaurant details, currency, timezone | Owner |

The other roles exist but have no screens yet. Each later phase adds its gate. The plan:

| Role | Main access |
| --- | --- |
| Owner | Everything, including staff and security settings |
| Manager | Operations, menu, reports |
| Kitchen | Kitchen orders |
| Cashier | POS orders and payments |
| Front desk | Tables and reservations |
| Delivery | Own assigned deliveries |
| Inventory | Stock, suppliers, purchasing |

## Money and pricing (Built, except discounts and tax)

- Amounts are stored as integers in the smallest currency unit. For PKR, 100 rupees is `10000`.
- `OrderPricing` prices orders on the server for checkout, and later for the POS.
- Orders keep a snapshot of names, prices, add-ons and the delivery fee. Discounts come with the POS in Phase 7.
- No tax is charged. A configurable rate, zero by default, is planned.

## Order lifecycle (Built)

| From | Allowed next status |
| --- | --- |
| Placed | Preparing, Cancelled |
| Preparing | Ready, Cancelled |
| Ready (delivery) | Out for delivery, Cancelled |
| Ready (pickup, dine-in) | Completed, Cancelled |
| Out for delivery | Completed, Cancelled |
| Completed, Cancelled | None |

- **Rules** are in the `OrderStatus` enum. `ChangeOrderStatus` is the only code that applies them. It locks the order, and `status` is not mass assignable.
- **History:** each change adds a row with the time, the person and their name at that moment. A cancellation needs a reason, which only staff see. The time an order was placed is its own `created_at`.
- **Staff screens:** `/admin/orders` starts with open orders and searches by number, name or phone. The print view is plain and narrow, so it suits a receipt printer.
- **Tracking:** `/track/{token}` uses the cart's random key. The database stores only its SHA-256 hash, so the link cannot be shown again after the guest's session ends.
- **Tracking privacy:** the page shows the area and the last three digits of the phone number, never the name, address, note, staff names or cancellation reason. It allows 30 requests a minute from one address, asks search engines not to index it, and sends no referrer.

Payment status will be separate from order status and comes with the POS in Phase 7.

## Reservation lifecycle (Planned, Phase 8)

Pending → Confirmed or Rejected. Confirmed → Arrived → Completed. Pending and Confirmed can be Cancelled. Confirmation locks the affected tables so concurrent requests cannot overbook.

## Inventory lifecycle (Planned, Phase 10)

Stock changes only through append-only ledger entries, written in the same transaction as the stock level and with the ingredient row locked. The exact moment of deduction and the wastage rule for cancelled orders are decided and documented in Phase 10.

## Kitchen board and broadcasting (Built)

- **Signal:** `PlaceOrder` and `ChangeOrderStatus` dispatch `OrdersChanged` after the transaction commits. It carries no data. A screen that receives it reads the orders from the server again, with its normal access check.
- **Channel:** `orders` is private, and `routes/channels.php` allows the `work-kitchen` gate. The subscription route needs a verified sign-in. Reverb accepts pages from the host in `APP_URL` only.
- **Delivery:** the queue worker sends the signal to Reverb, so guests never wait for it. If Reverb is down, the job fails and the order is still saved.
- **Fallback:** `/admin/kitchen` also polls every 15 seconds. Without Reverb it is slower, not wrong, and after a disconnection the next poll corrects it. After 45 seconds without an answer it warns that it has stopped updating.
- **Board:** new and cooking orders are sorted by the chosen time, or by the time they were placed. The kitchen can only start an order and mark it as ready. Tickets show dishes and the guest's note, but no name, phone number or address.
- **Sound:** the browser makes the tone, so there is no audio file. It is off after every page load, because browsers allow sound only after a tap.
- **Assets:** `resources/js/echo.js` loads only for accounts with the `work-kitchen` gate. Public pages do not carry it.

## Decision log

| Decision | Reason |
| --- | --- |
| Tests use PostgreSQL, not SQLite | Locking and constraints must behave as they do in production |
| Starter kit's single-file Livewire components | Follow the official default instead of a custom structure |
| Boost's `.mcp.json`, `boost.json` and `.claude/` stay untracked | They are generated; `CLAUDE.md` is tracked because it holds project rules |
| Larastan runs with a 1 GB memory limit | PHP's 128 MB default is too low for it |
| Settings use one typed row, not key-value pairs | Columns give types, validation and simple queries |
| Every price is on a variant | One rule for cart, POS and reports, with no special case for dishes with one size |
| Gates for menu access, not a policy per model | The rule is the same for every record; use a policy when a rule depends on the record |
| Images are resized with PHP's GD extension | Two widths need a few lines; Laravel's image API would add the Intervention Image package |
| Menu search uses `ILIKE` | The menu is small; add full-text search only if it grows |
| Native `<dialog>` for the phone menu | Focus trapping and Escape need no library |
| The cart is in the session, not in a table | Guests have no account, and an abandoned cart cleans itself up |
| The cart key is also the tracking token | One random secret does both jobs, and a repeated submission gets the same link |
| A unique key stops duplicate orders, not a lock | The database decides, even with several web servers |
| The broadcast is an empty signal | Nothing private can leak, and the database stays the only source of truth |
| The board always polls, also with Reverb | One simple rule covers a lost connection, a stopped worker and a missing Reverb server |
| CI runs a PostgreSQL service | Matches local tests |
