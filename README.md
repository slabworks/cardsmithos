# CardsmithOS

CardsmithOS is a free trading card repair and restoration management platform for shops. It brings customer records, repair jobs, and billing into one workspace. Each shop has its own team, so staff can work together on the same jobs.

## What shops can do

- **Handle intake.** Create customer records and submissions, prepare estimates, and send customers a link to sign a service waiver before work begins.
- **Track repairs.** Record each card’s condition before and after work, log repair steps and treatments, and annotate photos to document damage.
- **Keep customers informed.** Share repair updates and selected photos through a customer portal link that works without an account.
- **Manage shipping and billing.** Track incoming and outgoing shipments, record payments and expenses, and download PDF invoices. Set hourly or flat rates for card work.
- **Help customers find your shop.** Publish an opt-in directory listing with your location and contact details.

## Local development

Use PHP 8.5 with SQLite and GD support, Composer 2, and Node.js 22.12 or later with npm. The app uses Laravel 13, React 19, Inertia 3, Tailwind CSS 4, and Wayfinder.

From a fresh checkout, install dependencies, generate an application key, run migrations, and build the frontend:

```sh
composer setup
```

The default configuration uses SQLite, local media storage, and log-based email. Find email verification and other outgoing messages in `storage/logs/laravel.log`.

With Laravel Herd, open [CardsmithOS locally](https://cardsmithos.test). Run `npm run dev` for live frontend updates. Set `APP_URL` in `.env` to your Herd site’s URL so generated email links point to your local app. To process queued jobs such as photo thumbnail generation, run `php artisan queue:work --no-interaction` in a separate terminal.

Register to create a shop, or load demo data into a fresh local database with `php artisan db:seed --no-interaction`. The demo account is `test@example.com` with password `password`.

### Optional features

| Feature          | Local configuration                                                                                          |
| ---------------- | ------------------------------------------------------------------------------------------------------------ |
| Public inquiries | Set `INQUIRIES_ENABLED=true` in `.env`.                                                                      |
| Shop to-dos      | Set `TODOS_ENABLED=true` in `.env`.                                                                          |
| Card catalog     | Set `SCRYDEX_API_KEY` and `SCRYDEX_TEAM_ID` in `.env`, then run `php artisan catalog:sync --no-interaction`. |

### Private shop photos

Store card and inquiry photos on the private `local` disk or a private S3 bucket. The application issues expiring links for originals and thumbnails. With S3, block public access to the bucket and its objects, including through any CDN.

When upgrading an installation that used public local storage, remove the old `public/storage` symlink on **every web host** and remove any web-server alias exposing `storage/app/public`. Check the link target before removing the symlink. Preserve the underlying files. Laravel serves existing local photos recorded on the old disk through signed links. New uploads using `MEDIA_DISK=public` use the private local disk. Deploy the updated configuration and route cache on each host.

## Checks

Run `php artisan test --compact` for the PHP test suite or `composer types:check` for PHPStan level 10 analysis. Run `composer ci:check` for the full set of checks used in CI.

### Shop isolation tests

Run the cross-shop regression tests for workspace switching, revoked membership, deleted-shop links, browser history, and queued notifications with this command.

```sh
vendor/bin/pest tests/Feature/ShopIsolationTest.php tests/Feature/ShopNotificationIsolationTest.php tests/Feature/BrowserHistoryIsolationTest.php
```

The full feature suite also checks tenant boundaries in each workflow.

- Team member and invitation tests cover role changes, verified recipients, and attempts to manage another shop’s members or invitations.
- Customer, submission, card, and billing tests use records from two shops to check searches, nested writes, identifiers, invoice data, and dashboard totals.
- Inquiry, estimate, waiver, and portal tests check which customer details, signing links, and photos a shared link can reveal. Photo tests exercise signed access to both originals and thumbnails.
- Communication and reminder tests change membership, contact details, or portal access between queueing an email and delivering it.

See [CONTEXT.md](CONTEXT.md) for the product workflow and domain terminology.
