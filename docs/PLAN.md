# Implementation Plan

One phase at a time. A phase is ticked only when its acceptance criteria are met and its checks pass. Work then stops until the owner approves the next phase.

**Checks for every phase:** `composer test` (Pint, Larastan, Pest on PostgreSQL), `npm run build`, and a manual pass over the affected screens on phone and desktop widths.

**Docs for every phase:** this file, `docs/ARCHITECTURE.md` for anything structural, `docs/LEARNING.md` for each new Laravel concept, and `docs/SETUP.md` when setup or features change.

## Sequencing decisions

The original brief has a few forward dependencies. They are resolved like this:

- **Roles and policies start in Phase 3**, not Phase 11, because the admin panel, kitchen and POS all need them. Phase 11 adds staff management on top.
- **Public registration closes in Phase 3.** Until then the starter kit's open registration exists for local development only.
- **"Menu changes can be made through administration"** (Phase 2) is verified at the end of Phase 3, where the admin screens are built.
- **Basic tables and delivery zones arrive in Phase 4** because checkout needs them. Phases 8 and 9 add full management.
- **Stock deduction arrives in Phase 10** and hooks into the order lifecycle built in Phase 5.
- **Restaurant settings start in Phase 1** (identity) and grow with each phase that adds a setting.

---

## [x] Phase 0 — Environment and foundation

**Scope:** development environment, Laravel application, databases, tooling and documentation. No restaurant features.

**Deliverables:** PHP, Composer, Node and PostgreSQL; Laravel with the official Livewire starter kit; development and test databases; Pest, Pint, Larastan and Boost; project documentation.

**Acceptance criteria**
- [x] PHP, required extensions, Composer, Node and PostgreSQL work
- [x] Application and tests connect to separate PostgreSQL databases
- [x] Starter kit works and the application responds
- [x] Boost is configured and its generated guidelines are preserved
- [x] Environment files are ignored by Git; `LICENSE` and history are untouched
- [x] Test suite and production build pass

**Tests:** starter kit suite plus the test-database isolation test.

## [x] Phase 1 — Brand identity and design system

**Scope:** visual foundation and the public website shell.

**Deliverables:** design tokens (colour, type, spacing, radii, shadows); buttons, forms, cards, badges, dialogs and navigation; public layout with header, mobile navigation and footer; settings storage for restaurant identity; fictional-business disclosure in the footer.

**Acceptance criteria**
- [x] Distinctive, cohesive identity that does not look like the starter kit
- [x] Responsive from small phones to desktop
- [x] Tokens and components are reused, not duplicated
- [x] Keyboard, focus, contrast and reduced motion meet WCAG 2.2 AA
- [x] Restaurant name and contact details come from settings

**Notes:** the home page is a first version built on the shell; Phase 2 completes it with the menu and opening hours. Settings change through the database until Phase 3 adds a screen.

**Tests:** layout rendering, settings fallback and update, disclosure present.

## [x] Phase 2 — Customer website and menu

**Scope:** public pages and menu browsing.

**Deliverables:** menu schema (categories, items, variants, add-on groups, dietary and allergen data) with seed data; homepage, menu, category, item, search, about, contact, gallery, FAQ, privacy, terms and error pages; opening hours and closures; licensed local images with documented sources; page metadata and Open Graph tags.

**Acceptance criteria**
- [x] Menu content comes from the database
- [x] Search, filters and category navigation work
- [x] Variants and add-ons display correctly
- [x] Unavailable and sold-out items are clearly marked and cannot be purchased
- [x] No visible link leads to a missing page
- [x] Mobile experience is verified

**Notes:** there is no cart until Phase 4, so nothing can be bought online yet. Unavailable dishes also lose the call-to-order button. Menu, hours, closures and questions change through the database until Phase 3 adds screens. Menu photos are served in one size; Phase 3 image uploads should add a thumbnail.

**Tests:** availability rules, starting price, search and filters, hidden categories, public routes.

## [x] Phase 3 — Admin menu management

**Scope:** administration shell, roles and menu administration.

**Deliverables:** role enum and gates; admin layout; management of categories, items, variants, add-on groups, images, schedules, sold-out state and ordering; restaurant settings screen with logo upload; screens for opening hours, closures and questions; local-only demo accounts guarded against production.

**Acceptance criteria**
- [x] Authorized staff can manage all menu content
- [x] Unauthorized staff and guests are blocked on the server
- [x] Validation is comprehensive, including image uploads
- [x] Changes appear on the public website
- [x] Public registration is closed

**Notes:** access uses two gates, because no rule depends on a single record yet; policies start when one does. The first owner account comes from `php artisan owner:create`, and Phase 11 adds staff management. Currency decimals have no field, because changing them would change the value of every saved price. Demo photos keep one size; uploads get a thumbnail.

**Tests:** category and item CRUD, variant and add-on pricing, role restrictions, upload validation, seeder production guard.

## [x] Phase 4 — Cart and checkout

**Scope:** guest ordering from cart to created order.

**Deliverables:** cart that survives refreshes; delivery, pickup and dine-in checkout; delivery zones and fees; basic tables; scheduling; payment-method abstraction with cash methods; order creation with snapshots, order numbers and idempotency.

**Acceptance criteria**
- [x] A guest can place a complete order of each type
- [x] All prices and totals are calculated on the server
- [x] Repeated or concurrent submissions create one order
- [x] Item, variant, add-on and price details are snapshotted
- [x] Invalid slots, closed hours and unavailable items are rejected with clear messages
- [x] A failed checkout leaves no partial data

**Notes:** delivery zones and tables are seeded; their admin screens come in Phases 9 and 8, as planned. Ordering times are every 30 minutes, from 30 minutes ahead until two days ahead. A cart accepts up to 20 of a dish. The payment method follows from the order type, because cash is the only choice.

**Tests:** pricing, invalid variants and add-ons, quantities, zone fees and minimums, time slots, duplicate submissions, snapshots, order numbers.

## [x] Phase 5 — Order management and tracking

**Scope:** order lifecycle, administration and public tracking.

**Deliverables:** transition rules in one place; status history; cancellation with reason; order list with search and filters; order detail and print view; public tracking page.

**Acceptance criteria**
- [x] Only valid transitions are accepted, including delivery-only statuses
- [x] Every transition records time and responsible user
- [x] Tracking tokens are random and stored hashed
- [x] Tracking never exposes full phone numbers or addresses
- [x] Tracking is rate limited

**Notes:** the cart's random key is also the tracking token, so one secret does both jobs and only its hash is stored. Owner and manager handle orders for now; the kitchen gets its board in Phase 6 and the cashier the POS in Phase 7. The tracking page refreshes with a button; live updates start in Phase 6. A cancellation reason is visible to staff only.

**Tests:** every valid and invalid transition, cancellation, history, token access, privacy masking, rate limits, staff authorization.

## [x] Phase 6 — Kitchen and real-time operations

**Scope:** kitchen display with live updates.

**Deliverables:** Laravel Reverb and Echo; private channels; touch-friendly kitchen board with timers, filters and status controls; optional sound; reconnection and polling fallback.

**Acceptance criteria**
- [x] New orders appear without a refresh
- [x] Unauthorized users cannot subscribe
- [x] Payloads contain no private customer data
- [x] State is correct after a disconnection, and polling works without Reverb
- [x] Sound starts only after a user action and can be turned off

**Notes:** the broadcast is an empty signal, and every screen reads its orders from the server again. The board also polls every 15 seconds, so it needs no separate recovery after a disconnection. The kitchen moves orders to preparing and ready only. The order list of managers is live too; the public tracking page still refreshes with its button. Reverb needs a queue worker.

**Tests:** channel authorization, broadcast payloads, kitchen permissions, board filters, transitions from the board.

## [x] Phase 7 — POS and counter operations

**Scope:** fast staff order entry.

**Deliverables:** POS screen for walk-in, takeaway, phone and dine-in orders; quick customer entry; authorized discounts; payment recording; printable receipts; order history.

**Acceptance criteria**
- [x] Cashiers can create and complete an order with minimal navigation
- [x] Pricing uses the same server-side rules as checkout
- [x] Receipts show historical order data
- [x] Unauthorized access and discounts are blocked

**Notes:** a takeaway is a pickup order from the counter. Discounts, cancellations and refunds need a manager or the owner. Payments are cash or the shop's own card machine, which is recorded but not connected. Staff may sell outside opening hours, but sold-out dishes and serving times still apply. The receipt and the kitchen print are the same page.

**Tests:** cashier access, order creation by type, payment recording, receipt data, discount authorization.

## [x] Phase 8 — Tables, reservations and QR

**Scope:** dine-in floor management and bookings.

**Deliverables:** table management and floor overview; table occupancy tied to orders; reservation form and administration; table QR codes with regeneration, deactivation and print layouts.

**Acceptance criteria**
- [x] Table availability follows orders correctly
- [x] Conflicting or over-capacity reservations are rejected, including concurrent ones
- [x] QR tokens are random, validated and revocable
- [x] QR orders attach to the right table

**Notes:** occupancy is worked out from open orders and seated reservations, never stored. A request keeps a table at once, and a PostgreSQL exclusion constraint refuses overlaps. A party gets one table; larger parties call. No message is sent to guests, so staff confirm by phone. Codes are drawn with `bacon/bacon-qr-code`, which Fortify already installs.

**Tests:** occupancy, valid and invalid slots, conflicts, capacity, concurrency, token validation and revocation.

## [x] Phase 9 — Delivery management

**Scope:** dispatch and delivery staff workflow.

**Deliverables:** zone and fee administration; dispatch board; assignment; mobile task screen for delivery staff; completion confirmation. No GPS or external maps.

**Acceptance criteria**
- [x] Only eligible delivery orders can be assigned
- [x] Delivery staff see only their own assignments
- [x] Delivery statuses follow the central transition rules

**Notes:** a rider changes only until the food leaves. The rider completes a delivery and records the cash in one step. A manager can move a delivery for a rider without a phone. Rider screens poll, because riders may not listen to the orders channel.

**Tests:** assignment eligibility, record access, status flow, zone rules.

## [x] Phase 10 — Inventory and purchasing

**Scope:** ingredients, recipes, stock ledger and suppliers.

**Deliverables:** ingredients and units; recipes per item or variant; append-only stock movements; automatic deduction and reversal; low-stock alerts; suppliers; purchase orders with partial receiving; one documented deduction policy.

**Acceptance criteria**
- [x] Every stock change has a ledger entry that reconciles with current stock
- [x] Concurrent changes cannot corrupt stock
- [x] Cancelled orders reverse stock consistently and only once
- [x] Receiving updates stock and costs correctly

**Notes:** the deduction policy is: recipes leave stock when the kitchen starts an order; a cancellation before the food is ready gives everything back; later the food stays used. Orders are never blocked by stock, so stock can go below zero and is shown as out. Waste cannot exceed stock. Extras have no recipe. Costs are a moving average.

**Tests:** receiving, deduction, reversal, insufficient stock, concurrency, ledger reconciliation, permissions.

## [x] Phase 11 — Staff, customers and business tools

**Scope:** staff administration, CRM, coupons and loyalty.

**Deliverables:** staff accounts, profiles, activation and roles; optional shifts and attendance; customer profiles and history; coupons with limits; loyalty ledger with earning, spending, expiry and reversal rules.

**Acceptance criteria**
- [x] Role boundaries hold, and only privileged roles manage staff
- [x] Deactivated staff lose access
- [x] Customer data is visible only to authorized roles
- [x] Coupon and loyalty rules are enforced on the server, including usage limits under concurrency

**Notes:** the owner creates accounts, and the person chooses a password through an emailed link. Attendance is a start and an end; shift planning is not built. A customer is a phone number, which is not verified, so points can only be used by staff. Discounts apply in one sequence: coupon, staff discount, points. A cancelled order gives back its coupon use and its points. Points return to the restaurant when an order is refunded (Phase 12).

**Tests:** role matrix, deactivation, coupon conditions and limits, loyalty earning, spending and reversal.

## [x] Phase 12 — Financial records and reporting

**Scope:** expenses, payments and reports. This is operational reporting, not accounting or tax compliance.

**Deliverables:** expenses and categories; payment and refund history; audited adjustments; cash sessions; sales, product, category, payment, delivery, inventory, purchase, expense and customer reports; date filters and CSV export.

**Acceptance criteria**
- [x] Every figure comes from database records
- [x] Refunds, discounts, cancellations and tax are treated the same way in every report
- [x] Date ranges respect the restaurant timezone
- [x] Exports match the screen

**Notes:** an order counts on the day it was placed unless it is cancelled; dishes are counted before discounts on the order; a refund counts on the day the money went back. No tax is worked out, because tax rules need the owner's decision. A refund lowers the sales, while a correction only undoes a wrong entry. Cash payments belong to the till that is open. Expenses are voided, never edited. The screen and the CSV file are made from the same `Report` object.

**Tests:** aggregation with mixed orders, refunds and cancellations, timezone boundaries, export content, permissions.

## [x] Phase 13 — Final quality and portfolio preparation

**Scope:** full review and presentation.

**Deliverables:** review of routes, links, forms, permissions, workflows, accessibility, performance, SEO and security; fixes; final README with real screenshots, demo instructions and known limitations.

**Acceptance criteria**
- [x] Every workflow is exercised end to end
- [x] No broken links, N+1 queries or missing indexes on main screens
- [x] Accessibility and mobile checks pass
- [x] Documentation matches the code and claims only tested features

**Notes:** checked in a real Chromium browser with a week of sample trade: ten workflows from table code to report, every staff page as the owner and the rider, and the public pages with a sample of dishes, at 1280 and 390 pixels, with axe for WCAG 2.1 A and AA. Fixed: one overflow, badge and label contrast, and button names. One finding stays: three wide tables without links scroll by keyboard only where the browser makes scroll areas focusable, as Chrome and Firefox do. No page repeats a query per row. Not checked: a screen reader, Safari, a real tablet or printer.

**Tests:** complete suite plus an end-to-end walkthrough per role.

## [x] After the plan: preview on GitHub Pages

**Goal:** a free public link for a portfolio, without a server.

**Notes:** the public pages are exported as files and published by GitHub Actions. A project page shows the staff screens. Unused files of the starter kit were removed, and this plan moved to `docs`. Ordering, booking and staff screens are not part of the preview.

**Tests:** the export has every page, working links and nothing that needs a server.
