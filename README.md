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

## Checks

Run `php artisan test --compact` for the PHP test suite or `composer types:check` for PHPStan level 10 analysis. Run `composer ci:check` for the full set of checks used in CI.

See [CONTEXT.md](CONTEXT.md) for the product workflow and domain terminology.
