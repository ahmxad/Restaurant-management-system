# Restaurant-management-system

**Restaurant Management & Online Ordering System**

A restaurant operating platform with a public ordering website, built as a modular Laravel monolith. The demo brand is **ANGAAR — Desi Grill House**.

> **Fictional business.** ANGAAR does not exist. This is a portfolio demonstration, and all business and customer data is sample data.

**Preview:** [ahmxad.github.io/Restaurant-management-system](https://ahmxad.github.io/Restaurant-management-system/) shows the website and a [tour of the staff screens](https://ahmxad.github.io/Restaurant-management-system/project/). GitHub Pages has no server, so ordering, booking and signing in only work in a local installation.

## Status

All planned phases are built. See [docs/PLAN.md](docs/PLAN.md) for the notes of each phase and [Known limitations](#known-limitations) for what the application does not do.

## Features

**For guests**

- Website with a searchable menu, dish pages, opening hours, gallery and questions
- Ordering for delivery, pickup or a table, with extras, times and coupon codes
- A private link that shows how far the order is
- Table booking, and a printed code on each table that opens the menu for that table

**For staff**

- Point of sale with discounts, coupons, loyalty points, split payments and receipts
- Live kitchen board with timers, filters and a sound
- Orders with payments, refunds, corrections and a history of who did what
- Floor overview, reservations and table codes
- Dispatch, delivery areas and a phone screen for riders
- Ingredients, recipes, a stock ledger, suppliers and purchase orders
- Customers, coupons and loyalty points
- Staff accounts with seven roles, and attendance
- Till sessions, expenses, and nine reports with CSV export
- Editing of the menu, photos, hours, closures, questions and restaurant details

## Screenshots

Real screens with sample data. The photos are credited in [docs/IMAGE_CREDITS.md](docs/IMAGE_CREDITS.md).

| Website | Menu |
| --- | --- |
| ![Home page with grilled kebabs over coals](public/images/project/home.webp) | ![Menu with categories and search](public/images/project/menu.webp) |

| Point of sale | Kitchen board |
| --- | --- |
| ![Point of sale with dishes and the current order](public/images/project/pos.webp) | ![Kitchen board with new, cooking and ready orders](public/images/project/kitchen.webp) |

| Tables | Reports |
| --- | --- |
| ![Tables that are free or taken](public/images/project/tables.webp) | ![Sales by day for a chosen period](public/images/project/reports.webp) |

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

Reverb listens on port 8080. In production, keep `php artisan reverb:start` and `php artisan queue:work` running with a process manager, and set `REVERB_HOST`, `REVERB_PORT` and `REVERB_SCHEME` to the public address. Loyalty points expire through the scheduler, so add a cron line that runs `php artisan schedule:run` every minute.

### Demo accounts

Seeding creates one account per role, all with the password `password`. They are created only when `APP_ENV=local`.

| Account | Access today |
| --- | --- |
| `owner@angaar.example` | Everything except the rider's own list |
| `manager@angaar.example` | Everything except staff accounts, restaurant details and the rider's own list |
| `cashier@angaar.example` | Point of sale, till, orders and payments |
| `kitchen@angaar.example` | Kitchen board |
| `front_desk@angaar.example` | Tables and reservations |
| `delivery@angaar.example` | Own deliveries |
| `inventory@angaar.example` | Ingredients, recipes, suppliers and purchases |

### A short tour

1. As `front_desk@`, open **Tables**, create a code for a table and print it.
2. Without signing in, open the address in the code, add a dish and order with the coupon `WELCOME10`. Table orders need the restaurant to be open, so change **Opening hours** as the manager if it is closed now.
3. As `kitchen@`, start the order and mark it as ready. Its ingredients leave the stock.
4. As `cashier@`, open the till, take the payment and complete the order.
5. As `manager@`, look at **Reports**, **Customers** and **Ingredients**.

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

## The preview on GitHub Pages

`php artisan site:export <directory>` saves the public pages as plain files. [pages.yml](.github/workflows/pages.yml) runs it with the sample data and publishes the result on every push to `main`. The menu's search and filters run in the browser there. The rest of the application needs a PHP host with PostgreSQL.

## Known limitations

- Payment is by cash or a separate card machine. There is no online payment.
- No tax is worked out, and reports are not accounts.
- Guests get no email or message. Staff confirm a booking by phone.
- A phone number is not verified, so loyalty points can only be used by staff.
- A reservation takes one table; a larger party has to call.
- Extras have no recipe, so they do not lower stock.
- Attendance is only a start and an end. There is no shift planning, and a forgotten end cannot be corrected on screen.
- The tracking page does not refresh by itself.
- One restaurant only.

## Security notes

- Never commit `.env` or `.env.testing`.
- Public registration is closed, and every staff screen is checked on the server.
- Real payment gateways are not integrated, and card details are never collected.

## Documentation

- [docs/PLAN.md](docs/PLAN.md): roadmap and acceptance criteria
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): design and decisions
- [docs/IMAGE_CREDITS.md](docs/IMAGE_CREDITS.md): photo sources and license
- [docs/LEARNING.md](docs/LEARNING.md): Laravel concepts for Rails developers

## Future improvements

Possible work: online payment gateways, SMS or WhatsApp notifications, live delivery tracking and multiple branches.

## License

[MIT](LICENSE)
