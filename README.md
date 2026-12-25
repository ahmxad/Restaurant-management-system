# Restaurant-management-system

**Restaurant Management & Online Ordering System**

A restaurant operating platform with a public ordering website, built as a modular Laravel monolith. The demo brand is **ANGAAR — Desi Grill House**.

> **Fictional business.** ANGAAR does not exist. This is a portfolio demonstration, and all business and customer data is sample data.

## Status

Phases 0 to 6 are complete. The application has a brand identity, a public website with a searchable menu, dish pages and opening hours, staff sign-in with two-factor authentication and passkeys, and staff screens for the menu, photos, opening hours, closures, questions and restaurant details. Guests can order for delivery, pickup or their table and pay in cash, then follow the order through a private link. Owners and managers move orders through each step, cancel them with a reason and print them. The kitchen has a live board with timers, filters and an optional sound. The POS and other operations are planned and **not built yet**. See [PLAN.md](PLAN.md) for progress.

## Planned features

- Public website, menu, cart and guest checkout for delivery, pickup and dine-in
- Order management with secure public tracking
- Point of sale
- Tables, reservations and table QR codes
- Delivery dispatch
- Inventory, recipes, suppliers and purchasing
- Staff roles, customers, coupons and loyalty
- Expenses, cash sessions and reports

## Screenshots

Screenshots will be added when the main screens are finished.

## Technology

| Area | Tools |
| --- | --- |
| Backend | PHP 8.5, Laravel 13, Fortify |
| Frontend | Livewire 4, Blade, Flux UI, Tailwind CSS 4, Vite |
| Real time | Laravel Reverb, Laravel Echo |
| Database | PostgreSQL 18 |
| Quality | Pest 5, Pint, Larastan |

The design is described in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Requirements

- PHP 8.4 or newer with `pdo_pgsql`, `mbstring`, `xml`, `intl`, `bcmath`, `gd` (with WebP), `exif`, `pcntl`, `posix`, `sodium` and `zip`
- Composer 2
- Node.js 22.18 or newer in the 22.x line, or 24.11 or newer in the 24.x line
- PostgreSQL 18 (the version used for development)

On Fedora:

```shell
sudo dnf install php-cli php-pgsql php-mbstring php-xml php-intl php-bcmath php-gd php-process php-sodium php-pecl-zip postgresql-server postgresql nodejs nodejs-npm
```

Install Composer from [getcomposer.org](https://getcomposer.org/download/).

## Installation

### 1. Database

On a new Fedora installation, initialize and start PostgreSQL:

```shell
sudo postgresql-setup --initdb
sudo systemctl enable --now postgresql
```

Fedora uses `ident` authentication for local TCP connections. In `/var/lib/pgsql/data/pg_hba.conf`, change `ident` to `scram-sha-256` on the two `host all all` lines, then run `sudo systemctl reload postgresql`.

Create the role and both databases. The first command asks for a new password:

```shell
sudo -u postgres createuser --pwprompt angaar_app
sudo -u postgres createdb --owner=angaar_app angaar_dev
sudo -u postgres createdb --owner=angaar_app angaar_test
```

### 2. Environment

```shell
cp .env.example .env
```

Set `DB_PASSWORD` in `.env`. Then create the test environment:

```shell
cp .env .env.testing
```

In `.env.testing`, set `APP_ENV=testing` and `DB_DATABASE=angaar_test`. Git ignores both files.

### 3. Application

```shell
composer setup
php artisan key:generate --env=testing
```

`composer setup` installs dependencies, creates the application key, runs migrations, links public storage for menu photos and builds the frontend.

Create the keys for real-time updates, then build again, because the browser code contains the public key:

```shell
php artisan reverb:install
npm run build
```

Without this step everything works, but the kitchen board only updates every 15 seconds.

Load the fictional restaurant, its menu, hours and questions:

```shell
php artisan db:seed
```

Outside local development, create the first owner account:

```shell
php artisan owner:create
```

## Development

```shell
composer dev
```

This starts the development processes, including the web server, queue worker, Reverb and Vite. Open <http://localhost:8000>. Use `localhost`, not `127.0.0.1`, because passkeys are tied to the configured address.

Reverb listens on port 8080. In production, keep `php artisan reverb:start` and `php artisan queue:work` running with a process manager, and set `REVERB_HOST`, `REVERB_PORT` and `REVERB_SCHEME` to the public address.

### Demo accounts

Seeding creates one account per role, all with the password `password`. They are created only when `APP_ENV=local`.

| Account | Access today |
| --- | --- |
| `owner@angaar.example` | All staff screens |
| `manager@angaar.example` | All except restaurant details |
| `kitchen@angaar.example` | Kitchen board |
| `cashier@`, `front_desk@`, `delivery@` and `inventory@angaar.example` | Dashboard only, until their phases are built |

Public registration is closed. Mail is written to `storage/logs/laravel.log`, including the email verification link.

### Design reference

Open `/design-system` to see every token and component. The page is closed in production.

### AI assistance

Laravel Boost gives coding agents project-aware tools. Generate its local files with:

```shell
php artisan boost:install --guidelines --skills --mcp --no-interaction
```

## Tests and checks

| Check | Command |
| --- | --- |
| Tests | `php artisan test` |
| Formatting | `vendor/bin/pint` |
| Static analysis | `composer types:check` |
| Style, static analysis and tests | `composer test` |
| Production build | `npm run build` |

Tests use the separate `angaar_test` database and rebuild its tables.

## Security notes

- Never commit `.env` or `.env.testing`.
- Public registration is closed, and every staff screen is checked on the server.
- Real payment gateways are not integrated, and card details are never collected.

## Documentation

- [PLAN.md](PLAN.md): roadmap and acceptance criteria
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): design and decisions
- [docs/IMAGE_CREDITS.md](docs/IMAGE_CREDITS.md): photo sources and license
- [docs/LEARNING.md](docs/LEARNING.md): Laravel concepts for Rails developers

## Future improvements

Possible work after the planned phases: online payment gateways, SMS or WhatsApp notifications, live delivery tracking and multiple branches.

## License

[MIT](LICENSE)
