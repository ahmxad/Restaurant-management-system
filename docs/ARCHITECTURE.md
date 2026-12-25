# Architecture

This document describes the code as it is. Every section is built.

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

## Technology choices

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

## Code layout

| Path | Contents |
| --- | --- |
| `app/Actions` | Single-purpose business operations |
| `app/Concerns` | Traits shared by models, or by Livewire forms |
| `app/Events` | Broadcast events |
| `app/Models` | Eloquent models |
| `app/Providers` | Application bootstrapping, gates, Fortify views and rate limits |
| `app/Services` | Opening schedule, free tables, pricing, cart, reports and image storage |
| `app/Policies` | Rules that depend on one record |
| `resources/views/pages` | Full-page Livewire single-file components and auth views; staff screens are in `admin` |
| `resources/views/layouts`, `components` | Shared Blade layouts and components |
| `routes/web.php`, `routes/settings.php` | HTTP routes |
| `routes/channels.php` | Who may listen to a broadcast channel |
| `tests/Feature`, `tests/Unit` | Pest tests |

Listeners, jobs and notifications go in Laravel's default folders when first needed.

## Database

| Table | Purpose | Key constraints |
| --- | --- | --- |
| `users` | Staff accounts, including role, active flag and two-factor columns | Unique `email`; no role means no staff access |
| `attendances` | Start and end of work | One open row per person |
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
| `dining_tables` | Tables guests can order to | Unique name; at least one seat; unique random `qr_token` |
| `reservations` | Bookings of one table | An exclusion constraint refuses overlapping times on one table |
| `customers` | Guests, by phone number | Unique `phone_key`, the last ten digits |
| `orders` | Placed orders with copied names and amounts | Unique `token_hash`; total equals subtotal plus fee less discount; delivery needs an area and address, dine-in needs a table |
| `order_status_changes` | History of each order | Only cancellations have a reason, and they must have one |
| `order_items`, `order_item_add_ons` | Copied dishes, sizes, extras and prices | Deleted with the order; links to the menu become null when a dish is deleted |
| `order_discounts` | Why an order costs less | Amount above zero |
| `coupons` | Discount codes with limits | Unique code in capitals; at most 100 percent |
| `loyalty_entries` | Points ledger | An order earns, spends and returns points once |
| `payments` | Payments, refunds and corrections | Added, never changed; all but payments need a reason |
| `cash_sessions`, `cash_movements` | The till and cash without an order | One open till |
| `expense_categories`, `expenses` | Other costs | Voided with a reason, never edited |
| `ingredients`, `ingredient_menu_item_variant` | Stock and recipes | Recipe quantity above zero |
| `stock_movements` | Stock ledger | An order takes and returns an ingredient once |
| `suppliers`, `purchase_orders`, `purchase_order_lines` | Purchasing | Received never exceeds ordered |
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

## Routes

| Route | Access |
| --- | --- |
| `/` | Public home page |
| `/menu`, `/menu/{category}` | Menu with search and filters (Livewire) |
| `/menu/{category}/{item}` | Dish page |
| `/cart`, `/checkout` | Guest ordering (Livewire) |
| `/order-received` | Confirmation, only for the browser that placed the order |
| `/reserve` | Table booking; rate limited |
| `/table/{token}` | Opens the menu for the table whose code was scanned; rate limited |
| `/track/{token}` | Order tracking for anyone with the link; rate limited |
| `/about`, `/gallery`, `/contact`, `/questions`, `/privacy`, `/terms` | Public information pages |
| `/project` | What the whole system does, with screenshots |
| `/design-system` | Developer reference; returns 404 in production |
| `/login`, password reset, two-factor and passkey routes | Guests, through Fortify |
| `/dashboard` | Signed in with a verified email |
| `/admin/categories`, `/admin/dishes`, `/admin/extras` | Owner and manager: menu |
| `/admin/hours`, `/admin/closures`, `/admin/questions` | Owner and manager: website content |
| `/admin/orders`, `/admin/orders/{order}`, print view | Owner, manager and cashier: orders and payments |
| `/admin/pos`, `/admin/till` | Owner, manager and cashier: selling and the till |
| `/admin/tables`, printed codes, `/admin/reservations` | Owner, manager and front desk |
| `/admin/dispatch`, `/admin/zones` | Owner and manager: deliveries |
| `/admin/my-deliveries` | Delivery: own orders only |
| `/admin/ingredients`, `/admin/recipes`, `/admin/suppliers`, `/admin/purchases` | Owner, manager and inventory |
| `/admin/customers`, `/admin/coupons`, `/admin/expenses`, `/admin/reports` and its CSV export | Owner and manager |
| `/admin/staff`, `/admin/attendance` | Owner |
| `/admin/kitchen` | Owner, manager and kitchen: cooking board |
| `/admin/settings` | Owner: restaurant details |
| `/settings/profile` | Signed in |
| `/settings/appearance`, `/settings/security` | Signed in and verified; security also asks for the password again |
| `/up` | Health check |

## Restaurant settings

`RestaurantSettings` is bound as a scoped service, so every view that injects it shares one query per request. With no saved row it falls back to `APP_NAME` and leaves the other details out. The seeder creates the demo restaurant and never overwrites saved values.

## Public menu

- **Prices** live only on variants. A dish with one size has one variant. A dish without a variant stays hidden, because it has no price.
- **Visibility:** the `visible()` scopes on `MenuCategory` and `MenuItem` decide what guests see. Hidden dishes return 404.
- **Availability:** `MenuItem::availabilityAt()` returns available, sold out or outside its serving times. The cart and POS must use the same method.
- **Time windows:** hours and serving times share `HasWeeklyWindow`. A window that ends at or before its start runs past midnight.
- **Opening state:** `OpeningSchedule` answers whether the restaurant is open, in the restaurant's timezone. A closure cancels the windows that begin on its dates, so a late night before it still finishes.
- **Images** are on the `public` disk and need `php artisan storage:link`. Dish rows and staff lists use `thumbnailUrl()`.
- **Error pages** do not query the database, so they still render when it is down.

## Menu administration

- **Screens** are Livewire components in `resources/views/pages/admin`. Larastan checks their PHP too.
- **Saving:** `SaveMenuItem` and `SaveAddOnGroup` lock the parent row and write everything in one transaction. `SyncPricedRows` keeps the ID of a renamed variant or extra, so later records can refer to it.
- **Prices** are typed in whole units and converted by `RestaurantSettings::parseMoney()` without floats.
- **Weekly times** for dishes and opening hours share one editor. Overlapping times are refused, including past midnight and from Saturday into Sunday.
- **Order:** `MoveRecord` moves a record one place among its siblings. Buttons, not dragging, so it works with a keyboard.
- **Addresses:** a slug is made once from the name and survives a rename, so links keep working.
- **Uploads:** `ImageStore` accepts JPG, PNG and WebP up to 2 MB, redraws them as WebP in two widths, and deletes the replaced file. Demo photos are never deleted, because records share them.

## Design system

- **Tokens:** `resources/css/app.css`, in the Tailwind `@theme` block. Coal and parchment are grounds, saffron is the action colour, chilli is for focus and rare emphasis.
- **Grounds:** `ground-coal`, `ground-parchment` and `ground-saffron` set the background, text and focus colours together.
- **Type:** Rakkas for display, Anek Latin for everything else. Both are served locally.
- **Public pages:** `x-layouts::public` with the `x-site.*` components. They have one fixed look.
- **Forms and staff screens:** Flux. It reads the same tokens, and its zinc, red and amber shades are tuned to the brand and to AA contrast. Light and dark modes follow the user.
- **Motion:** one entrance on page load and small hover changes. Reduced motion switches both off.
- **Reference:** `/design-system` shows the tokens, calls to action and Flux components.

Image sources are in [IMAGE_CREDITS.md](IMAGE_CREDITS.md).

## Cart and checkout

- **Cart:** the session keeps variant IDs, add-on IDs and quantities, never prices. A menu change shows in the cart at once.
- **Pricing:** `OrderPricing` turns those IDs into priced `OrderLine` objects. `OrderLine::problem()` explains why a line cannot be ordered. The POS uses the same classes.
- **Placing:** `PlaceOrder` checks opening hours, time, dishes, area and table again, then writes the order in one transaction.
- **Changed prices:** the server remembers the total it showed. If the total differs when the guest submits, the order is refused and the new total is shown.
- **One order per cart:** each cart has a random key, and the hash of it is unique in `orders`. A repeated or simultaneous submission returns the first order.
- **Times:** `OpeningSchedule::slots()` lists them from the opening hours and closures. Orders store UTC, and an empty time means as soon as possible.
- **Order number:** 1000 plus the ID. It is for speaking aloud and never gives access.

## Security boundaries

CSRF protection, hashed passwords, and rate limits on login, two-factor, passkeys, checkout, coupon codes, bookings, table codes and tracking. In production, destructive database commands are blocked and passwords must be strong.

Public registration is closed. `php artisan owner:create` makes an owner account. Every staff screen checks its gate in the route and again in the component on every request, so losing a role takes effect at once. `role` is not mass assignable.

`SignOutInactiveUsers` runs on every web request, so switching off an account ends its session at the next click, however the person signed in. The gates check the same flag.

## Roles

The `Role` enum gives one role per account. Gates in `AppServiceProvider` map roles to abilities.

| Gate | Allows | Roles besides the owner |
| --- | --- | --- |
| `manage-content` | Menu, opening hours, closures, questions | Manager |
| `manage-orders` | Every order, with contact details and payments | Manager, cashier |
| `use-pos` | Point of sale and till | Manager, cashier |
| `approve-exceptions` | Discounts, cancellations, refunds and corrections | Manager |
| `manage-floor` | Tables, codes and reservations | Manager, front desk |
| `manage-deliveries` | Dispatch and delivery areas | Manager |
| `deliver-orders` | Own deliveries. The owner does not have it | Delivery |
| `work-kitchen` | Kitchen board, without contact details | Manager, kitchen |
| `manage-inventory` | Ingredients, recipes, suppliers, purchases | Manager, inventory |
| `view-customers`, `manage-coupons`, `view-finance` | Customers, coupons, expenses and reports | Manager |
| `manage-staff`, `manage-settings` | Accounts, attendance, restaurant details | None |

`OrderPolicy::deliver` is the one policy: a rider may only touch an order that is assigned to them.

## Money and pricing

- Amounts are stored as integers in the smallest currency unit. For PKR, 100 rupees is `10000`.
- `OrderPricing` prices orders on the server for checkout and the POS.
- Orders keep a snapshot of names, prices, add-ons, the delivery fee and each discount.
- Discounts apply in one sequence inside `PlaceOrder`: coupon, staff discount, loyalty points. Together they never exceed the food.
- No tax is worked out. Rates, inclusive prices and rounding are the owner's decision.

## Order lifecycle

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

Payments are separate from the order status, because a guest may pay before or after eating. `Order::due()` works out what is still to pay.

## Point of sale and payments

- **Same rules:** the POS keeps its own cart in the session and calls `PlaceOrder` like the website. Staff may sell outside opening hours and to a guest without a phone number.
- **Paying:** `RecordPayment` locks the order, so two tills cannot both take the full amount. An order that is paid at once is saved in one transaction with its payment.
- **Money back:** `ReturnPayment` adds a refund or a correction with a reason. A refund lowers the sales. A correction undoes a wrong entry, so the guest owes the amount again.
- **Till:** cash payments belong to the till that is open. They take a shared lock on it, and closing takes the full lock, so no payment slips past the closing total. A difference needs a note.

## Tables and reservations

- **Occupied** is worked out from open orders and seated reservations. Nothing is stored, so it cannot go stale.
- **Free times:** `TableAvailability` offers opening times that leave room for the whole visit. A party gets the smallest free table that fits. Several tables cannot be joined.
- **Double booking:** `BookTable` locks the candidate tables. The exclusion constraint is the last line of defence.
- **Codes:** a table code holds 40 random characters. A new code stops the old one, and checkout reads the table again before ordering.

| From | Allowed next status |
| --- | --- |
| Pending | Confirmed, Rejected, Cancelled |
| Confirmed | Arrived, Cancelled |
| Arrived | Completed |

## Delivery

`AssignRider` gives a delivery to an active rider until the food leaves. The rider's page shows only their own open orders. Completing a delivery and recording its cash happen in one transaction.

## Inventory

- **Ledger:** `MoveStock` is the only code that changes stock. It locks the ingredient, writes the movement and stores the new level together, so the ledger always adds up to the stock.
- **Deduction:** recipes leave stock when the kitchen starts an order. A cancellation before the food is ready gives everything back. After that the food is cooked and stays used. A unique index makes both happen once.
- **Shortages:** an order is never blocked by stock, because the kitchen knows better than the records. Stock can go below zero and is shown as out. Waste cannot exceed stock.
- **Units:** whole grams, millilitres or pieces. Costs are a moving average per thousand units.
- **Purchases:** Draft → Ordered → Partly received → Received. Cancelling gives up what has not arrived.

## Customers, coupons and loyalty

- **Customer:** orders with one phone number form one customer. The number is not verified, so the website never reveals that a customer exists.
- **Coupons:** `PlaceOrder` locks the coupon row until the order is saved, so the last use cannot be taken twice. A cancelled order gives its use back.
- **Points:** earned when an order is completed, from the food after discounts. Only staff can use them, those that expire first before the others. Cancelling returns used points, and a refund takes back earned ones. `loyalty:expire` runs daily.

## Reports

`Reports` builds every table and `Report` turns it into the screen and the CSV file. One set of rules holds everywhere:

- An order counts on the day it was placed, on the restaurant's clock, unless it is cancelled.
- Dish and category totals are before discounts on the order, so both equal the food column of the sales report.
- A refund counts on the day the money went back. The payments report also shows money of cancelled orders.
- Text that a spreadsheet would run as a formula is escaped in the file.

## Kitchen board and broadcasting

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
| Occupancy, points balance per lot and stock are never edited by hand | Each comes from records, so a wrong number can be traced |
| Overlap is refused by the database | `btree_gist` was not available, so the constraint uses one-element ranges for the table |
| Stock never blocks an order | A missing count must not stop the kitchen |
| Points are used by staff only | A typed phone number proves nothing |
| No tax calculation | Tax rules are a legal decision that needs the owner |
| The Pages preview is exported from the real views | One set of templates. `app.static_site` leaves out what needs the server or would go stale |
| CI runs a PostgreSQL service | Matches local tests |
