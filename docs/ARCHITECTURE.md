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
| Queue, cache, sessions | Database driver | No extra service needed at this size |
| Quality | Pest 5, Pint, Larastan level 7 | Tests, formatting and static analysis |

## Code layout (Built)

| Path | Contents |
| --- | --- |
| `app/Actions` | Single-purpose business operations |
| `app/Models` | Eloquent models |
| `app/Providers` | Application bootstrapping, Fortify views and rate limits |
| `resources/views/pages` | Full-page Livewire single-file components and auth views |
| `resources/views/layouts`, `components` | Shared Blade layouts and components |
| `routes/web.php`, `routes/settings.php` | HTTP routes |
| `tests/Feature`, `tests/Unit` | Pest tests |

Enums, policies, events, listeners, jobs and notifications go in Laravel's default folders when first needed.

## Database (Built)

The framework and authentication tables exist, plus restaurant settings.

| Table | Purpose | Key constraints |
| --- | --- | --- |
| `users` | Accounts, including two-factor columns | Unique `email` |
| `passkeys` | WebAuthn credentials | `user_id` → `users` with cascade delete; unique `credential_id` |
| `restaurant_settings` | Name, tagline, description, address, phone, email | One row only, enforced by a unique index on a constant |
| `sessions` | Login sessions | Indexed `user_id`, `last_activity` |
| `password_reset_tokens` | Password reset | Primary key `email` |
| `cache`, `cache_locks` | Cache store | |
| `jobs`, `job_batches`, `failed_jobs` | Queue | |

`User` has many passkeys. There are no other relationships yet.

### Databases and access

- `angaar_dev` for development and `angaar_test` for tests, both owned by the `angaar_app` role.
- `angaar_app` is not a superuser and cannot create databases or roles.
- Other roles cannot connect to either database. Local TCP connections need a password (SCRAM).
- `phpunit.xml` forces the test database name, because tests rebuild their schema and must never reach development data.

## Routes (Built)

| Route | Access |
| --- | --- |
| `/` | Public home page |
| `/design-system` | Developer reference; returns 404 in production |
| `/login`, `/register`, password reset, two-factor and passkey routes | Guests, through Fortify |
| `/dashboard` | Signed in with a verified email |
| `/settings/profile` | Signed in |
| `/settings/appearance`, `/settings/security` | Signed in and verified; security also asks for the password again |
| `/up` | Health check |

## Restaurant settings (Built)

`RestaurantSettings` is bound as a scoped service, so every view that injects it shares one query per request. With no saved row it falls back to `APP_NAME` and leaves the other details out. The seeder creates the demo restaurant and never overwrites saved values.

## Design system (Built)

- **Tokens:** `resources/css/app.css`, in the Tailwind `@theme` block. Coal and parchment are grounds, saffron is the action colour, chilli is for focus and rare emphasis.
- **Grounds:** `ground-coal`, `ground-parchment` and `ground-saffron` set the background, text and focus colours together.
- **Type:** Rakkas for display, Anek Latin for everything else. Both are served locally.
- **Public pages:** `x-layouts::public` with the `x-site.*` components. They have one fixed look.
- **Forms and staff screens:** Flux. It reads the same tokens, and its zinc, red and amber shades are tuned to the brand and to AA contrast. Light and dark modes follow the user.
- **Motion:** one entrance on page load and small hover changes. Reduced motion switches both off.
- **Reference:** `/design-system` shows every token and component.

Image sources are in [IMAGE_CREDITS.md](IMAGE_CREDITS.md).

## Security boundaries

**Built:** CSRF protection, hashed passwords, and rate limits on login, two-factor and passkeys. In production, destructive database commands are blocked and passwords must be strong.

**Known gap:** public registration is open until Phase 3 replaces it with staff accounts. Do not deploy before then.

**Planned:** policies and gates on every staff action, random tokens for tracking and QR links, rate limits on public forms, and private broadcast channels.

## Roles (Planned, Phase 3)

| Role | Main access |
| --- | --- |
| Owner | Everything, including staff and security settings |
| Manager | Operations, menu, reports |
| Kitchen | Kitchen orders |
| Cashier | POS orders and payments |
| Front desk | Tables and reservations |
| Delivery | Own assigned deliveries |
| Inventory | Stock, suppliers, purchasing |

## Money and pricing (Planned, Phases 2–4)

- Amounts are stored as integers in the smallest currency unit. For PKR, 100 rupees is `10000`.
- One server-side pricing component serves both checkout and POS.
- Order lines keep a snapshot of names, prices, add-ons, fees and discounts.
- Tax is configurable and defaults to zero.

## Order lifecycle (Planned, Phase 5)

| From | Allowed next status |
| --- | --- |
| Placed | Preparing, Cancelled |
| Preparing | Ready, Cancelled |
| Ready (delivery) | Out for delivery, Cancelled |
| Ready (pickup, dine-in) | Completed, Cancelled |
| Out for delivery | Completed, Cancelled |
| Completed, Cancelled | None |

One component owns these rules. Every change records the time and responsible user, and cancellation needs a reason. Payment status is separate from order status.

## Reservation lifecycle (Planned, Phase 8)

Pending → Confirmed or Rejected. Confirmed → Arrived → Completed. Pending and Confirmed can be Cancelled. Confirmation locks the affected tables so concurrent requests cannot overbook.

## Inventory lifecycle (Planned, Phase 10)

Stock changes only through append-only ledger entries, written in the same transaction as the stock level and with the ingredient row locked. The exact moment of deduction and the wastage rule for cancelled orders are decided and documented in Phase 10.

## Broadcasting (Planned, Phase 6)

Laravel Reverb sends kitchen and order updates over private channels. Payloads carry only what the screen needs, and clients re-read state from the server after reconnecting. Polling is the fallback.

## Decision log

| Decision | Reason |
| --- | --- |
| Tests use PostgreSQL, not SQLite | Locking and constraints must behave as they do in production |
| Starter kit's single-file Livewire components | Follow the official default instead of a custom structure |
| Boost's `.mcp.json`, `boost.json` and `.claude/` stay untracked | They are generated; `CLAUDE.md` is tracked because it holds project rules |
| Larastan runs with a 1 GB memory limit | PHP's 128 MB default is too low for it |
| Settings use one typed row, not key-value pairs | Columns give types, validation and simple queries |
| Native `<dialog>` for the phone menu | Focus trapping and Escape need no library |
| CI runs a PostgreSQL service | Matches local tests |
