# CardsmithOS

Multi-tenant CMS for trading card repair shops.

Slabworks (`slabworks.ca`) is the first shop on the platform: a boutique repair studio specializing in Pokémon, One Piece, Riftbound, and Magic, while supporting most popular TCGs. CardsmithOS is the operating system for that shop and for other independent repairers who need the same workflow.

This file is the product source of truth. Implementation details live in code.

## What it is

A shop team signs up, then:

1. Configures **shop profile / business settings**
2. Creates **customers**
3. Opens **submissions** for those customers
4. Collects a **waiver** (required before work starts)
5. Adds **cards** (with photos, TCG, condition before/after)
6. Records **inbound and outbound shipments**
7. Records **payments** and generates **invoices / PDFs**
8. Tracks **shop expenses**
9. Optionally lists the shop in the **public directory** (location + contact, no prices)

The previous codebase (`~/Herd/cardsmithos-bak`) is the domain reference. This project is a rebuild on the Laravel React Starter Kit, not a copy-paste. No data import from the backup app — start fresh.

## Stack

| Layer          | Choice                                                               |
| -------------- | -------------------------------------------------------------------- |
| App            | Laravel 13, PHP 8.3+                                                 |
| UI             | React 19, Inertia.js 3, Tailwind CSS 4, React Starter Kit            |
| Auth           | Laravel Fortify (registration, login, password reset, 2FA, passkeys) |
| Routing / TS   | Wayfinder                                                            |
| Mail           | Postmark                                                             |
| Database       | MySQL                                                                |
| Cache / queues | Redis                                                                |
| Files          | S3-compatible object storage (card photos, invoice PDFs)             |
| Hosting        | Laravel Cloud                                                        |
| Tests          | Pest 5                                                               |

Frontend package versions and Fortify views already ship with the starter kit. Do not replace Fortify with a custom auth stack.

## Tenancy

The starter kit already has **Teams**. A team is a shop.

- A user can belong to one or more teams (owner / admin / member).
- Registration creates a personal team.
- The current team (`current_team_id` + team slug in the URL) is the tenant boundary.
- Every shop resource belongs to a **team**: customers, submissions, cards, payments, shipments, waivers, expenses, and business settings. Every team, including the auto-created personal team, is a shop.
- `user_id` on a record means “who created it,” not “who owns it.”

**Authorization:** any member of a team can create, view, update, and delete that team’s resources. Starter-kit team _management_ (rename, invite, role changes, delete team) still follows Owner / Admin / Member permissions.

This is a change from the backup app, which scoped everything to `user_id`.

## Free access

CardsmithOS is free forever for every shop. All features are included, with unlimited customers, submissions, cards, waivers, photos, invoices, and expenses. Shops set their own prices for repair work.

## Core workflow

```
Team (shop) ── BusinessSettings / shop profile
  ├── Users (any teammate can operate on shop data)
  ├── Expenses
  └── Customers
        └── Submissions
              ├── Waiver (one, required before work)
              ├── Cards (+ photos)
              ├── Payments
              ├── Invoice / PDF
              └── Shipments (inbound + outbound)
```

### Users

Repairers create and manage their own accounts through Fortify:

- Register, log in, log out
- Verify email (Postmark)
- Reset password
- Update profile and password
- Two-factor authentication
- Passkeys (starter kit default)
- Invite teammates onto a shop team

Customers do **not** get app accounts. They are records owned by a shop.

### Shop profile / business settings

One `BusinessSettings` row per team. Rates and tax stay **internal** (invoices and card fees). The public directory never shows prices.

| Field                    | Notes                                                       |
| ------------------------ | ----------------------------------------------------------- |
| `team_id`                | Tenant, unique                                              |
| `company_name`           | Shop display name                                           |
| `store_slug`             | Public URL slug (`/c/{slug}`)                               |
| `bio`                    | Public description                                          |
| `hourly_rate`            | Internal; used when the shop bills hourly                   |
| `default_fixed_rate`     | Internal; used when the shop bills flat per card            |
| `currency`               | `Currency` enum: `USD`, `CAD`, `EUR` (invoices / fees only) |
| `tax_rate`               | Percent applied on invoices                                 |
| `contact_email`          | Public contact                                              |
| `contact_phone`          | Public contact, optional                                    |
| `instagram_handle`       | Optional public                                             |
| `tiktok_handle`          | Optional public                                             |
| `country`                | ISO-3166 alpha-2; directory filter                          |
| `location_name`          | City / region label; directory filter                       |
| `is_listed_in_directory` | Opt in to `/directory`                                      |

A shop can be hourly, flat-rate, or both. Card fees use the shop defaults and can be overridden per card.

### Public directory

A simple find-a-repairer list. Public, no login. **No prices, no rates, no hide-pricing toggle.**

- `/directory` — shops with `is_listed_in_directory = true` and a slug, **filterable by location** (country / city)
- `/c/{slug}` — name, bio, location, contact email / phone, social handles

Directory listing is a shop setting, not a separate product. Hourly and flat rates never appear on these pages.

### Customers

A customer is a person who sends cards to a shop.

| Field                 | Notes                                            |
| --------------------- | ------------------------------------------------ |
| `team_id`             | Tenant                                           |
| `user_id`             | Who created the record                           |
| `name`                | Required                                         |
| `email`               | Optional but preferred for waiver / invoice mail |
| `phone`               | Optional                                         |
| `platform`            | `CustomerPlatform`                               |
| `handle`              | Social handle or contact value for that platform |
| `referral_source`     | `ReferralSource`                                 |
| `address_line`        | Street                                           |
| `address_city`        |                                                  |
| `address_region`      | State / province                                 |
| `address_postal_code` |                                                  |
| `address_country`     |                                                  |

`CustomerPlatform` and `ReferralSource`: Instagram, Facebook, TikTok, YouTube, X/Twitter, Email, Website, In person, Referral, Other.

The customer address is the default for shipments. A shipment can override it.

### Submissions

A submission is one repair job for one customer.

| Field         | Notes                                                         |
| ------------- | ------------------------------------------------------------- |
| `team_id`     | Tenant                                                        |
| `user_id`     | Who created the job                                           |
| `customer_id` | Required                                                      |
| `status`      | `SubmissionStatus`: Pending, In Progress, Complete, Cancelled |
| `notes`       | Free text                                                     |

A submission has:

- one waiver
- many cards
- many payments
- many shipments
- invoices generated from its cards / extras

**Waiver gate:** status cannot move to In Progress (and cards cannot start work) until the waiver is signed.

### Waiver

One waiver per submission. Must be signed before work starts.

- Shop generates a signed, expiring public URL
- Customer opens the link (no login)
- Customer enters name + email and accepts the agreement
- Store signer name, email, IP, user agent, agreement text snapshot, and `signed_at`

Links expire (default 30 days). Already-signed and expired links have distinct public states.

### Cards

A card is one item inside a submission.

| Field              | Notes                                                          |
| ------------------ | -------------------------------------------------------------- |
| `submission_id`    | Parent job                                                     |
| `name`             | Card name / identifier                                         |
| `tcg`              | `Tcg` enum                                                     |
| `work_done`        | Text description of the repair                                 |
| `status`           | `CardStatus`: Pending, In Progress, Repaired, Failed, Complete |
| `condition_before` | `CardCondition`                                                |
| `condition_after`  | `CardCondition`                                                |
| `restoration_time` | Integer seconds (used when billing hourly)                     |
| `rate_type`        | `hourly` or `flat`                                             |
| `estimated_fee`    | Decimal; computed or overridden                                |
| photos             | S3 media collection on the card                                |

`Tcg`: Pokémon, One Piece, Riftbound, Magic, Lorcana, Yu-Gi-Oh, Other.

`CardCondition`: Damaged, Heavily Played, Moderately Played, Lightly Played, Near Mint.

Fee rules:

- `hourly` → `estimated_fee = (restoration_time / 3600) × shop.hourly_rate` unless the user overrides the fee
- `flat` → `estimated_fee` defaults to `shop.default_fixed_rate` unless overridden
- Default `rate_type` follows whichever shop rate is set (hourly if only hourly, flat if only flat, user chooses if both)

### Payments

Payments a shop receives from its customer for a submission.

| Field           | Notes                            |
| --------------- | -------------------------------- |
| `submission_id` | Parent job                       |
| `amount`        | Decimal, 2 places, shop currency |
| `paid_at`       | Date                             |
| `method`        | `PaymentMethod`                  |
| `reference`     | Optional external id / note      |

`PaymentMethod`: E-transfer, Venmo, Cash App, Zelle, Cash, Card, Bank transfer, Check, Other.

### Shipments

Inbound (customer → shop) and outbound (shop → customer).

| Field             | Notes                                            |
| ----------------- | ------------------------------------------------ |
| `submission_id`   | Parent job                                       |
| `direction`       | `ShipmentDirection`: Inbound, Outbound           |
| `amount`          | Decimal, 2 places                                |
| `shipped_at`      | Date                                             |
| `reference`       | Optional                                         |
| `tracking_number` | Optional                                         |
| address fields    | Default from the customer; editable per shipment |

### Invoices (PDF)

A shop generates an invoice from a submission. **Invoices are one-off PDFs, not stored records** — no `Invoice` model, no invoice numbering, nothing written to disk.

- Line items from selected cards (hourly hours × rate, or flat fee), each price editable before download
- Optional extras: shipping, packaging, handling
- Tax from `BusinessSettings.tax_rate`
- Currency from shop settings
- Company name / shop profile on the header
- Streamed as a download (DomPDF via `barryvdh/laravel-dompdf`)

Approved dependencies: `barryvdh/laravel-dompdf`, `spatie/laravel-medialibrary`.

### Expenses

Shop operating costs, scoped to the team.

| Field         | Notes                                                                        |
| ------------- | ---------------------------------------------------------------------------- |
| `team_id`     | Tenant                                                                       |
| `user_id`     | Who created it                                                               |
| `description` | Required                                                                     |
| `amount`      | Decimal, shop currency                                                       |
| `category`    | `ExpenseCategory`: Supplies, Shipping, Equipment, Software, Marketing, Other |
| `occurred_at` | Date                                                                         |
| `notes`       | Optional                                                                     |

## Enums

Use backed string enums with `label()` (and `color()` where the UI needs it). Persist the enum value, not the label.

## Auth and mail

- Fortify handles all authentication screens and endpoints. Inertia pages live under `resources/js/pages/auth`.
- Transactional mail goes through Postmark: verification, password reset, team invitations, and waiver links.
- Rate-limit authentication and waiver-signing endpoints.

## Infrastructure

Laravel Cloud is the production target.

- MySQL for application data
- Redis for cache, sessions, and queues
- S3-compatible disk for card photos and generated PDFs
- Do not assume local disk in production

Activate the `deploying-to-cloud` skill when configuring Cloud environments, resources, or deploys.

## Testing

Every feature has Pest 5 coverage. Feature tests are the default.

Preferred run:

```bash
./vendor/bin/pest --tia --parallel
```

Narrower runs during development:

```bash
php artisan test --compact tests/Feature/SomeFeatureTest.php
```

Rules:

- Auth, CRUD, authorization, directory, invoices, and public waiver flows all get tests
- Use factories and model states; do not hand-roll fixture graphs
- Cover the happy path and important failure modes (other-team access, unsigned waiver blocking work, expired waiver, validation)
- Fake external HTTP calls in tests
- Read the `testing-best-practices` skill before writing tests
- After a focused run passes, ask for a full `php artisan test --compact`

## Source of the previous app

`~/Herd/cardsmithos-bak` is the reference for domain language, waiver copy, directory UI, invoice PDF layout, and payment/shipping shapes. Prefer the model in **this** file when the two disagree.

| Backup app                                                | CardsmithOS (this rebuild)                                          |
| --------------------------------------------------------- | ------------------------------------------------------------------- |
| Tenant = `user_id`                                        | Tenant = Team                                                       |
| Customer `contact_detail` + `platform`                    | Customer `email`, `phone`, `platform`, `handle`, address            |
| Referral on the submission                                | Referral on the customer                                            |
| Waiver owned by user, not a submission                    | One waiver per submission; required before work                     |
| Shipments = returns only                                  | Inbound + outbound; address inferred from customer                  |
| Single card `condition`                                   | `condition_before` + `condition_after`                              |
| `restoration_hours` (decimal)                             | `restoration_time` (seconds) + hourly/flat `rate_type`              |
| No TCG on card                                            | `Tcg` enum                                                          |
| Card statuses: backlog / pending / in progress / repaired | pending / in progress / repaired / failed / complete                |
| Photos optional / flagged off                             | Photos belong on the Card model                                     |
| Directory showed rates (hideable)                         | Directory is location + contact + socials only; rates stay internal |
