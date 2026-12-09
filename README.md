# CardsmithOS

CardsmithOS is a free trading card repair and restoration management platform for shops. It brings customer records, repair jobs, and billing into one workspace. Each shop has its own team, so staff can work together on the same jobs.

Built with Laravel, Inertia, and React. Each shop manages its own records. Restorers can also browse community repair attempts by card or set.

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

Start the local web server, frontend watcher, queue worker, and log viewer together:

```sh
composer dev
```

Open the address printed by the web server. If you use Laravel Herd, open the site through Herd, set `APP_URL` in `.env` to that address, and run `npm run dev` and `php artisan queue:work` in separate terminals. To try scheduled treatment reminders locally, also run `php artisan schedule:work`.

Register to create an empty shop, or run this after `composer setup` to explore a demo:

```sh
php artisan app:setup
```

Sign in as `test@example.com` with password `password`. In **Cards**, open **Moon Atlas practice card** and select **Photos** to compare the bent corner before and after repair. The two bundled images are synthetic examples created for this project. Demo setup works offline and can be rerun to restore a missing example photo.

Add `--shipping-prices` to refresh Canada Post flat-rate box estimates, or `--catalog` to import up to 25 cards using your Scrydex credentials. Catalog image downloads use private S3 storage. Set `SCRYDEX_IMAGES=false` to import metadata without S3. Both flags can be used together.

### Optional features

| Feature          | Local configuration                                                                                          |
| ---------------- | ------------------------------------------------------------------------------------------------------------ |
| Public inquiries | Set `INQUIRIES_ENABLED=true` in `.env`.                                                                      |
| Shop to-dos      | Set `TODOS_ENABLED=true` in `.env`.                                                                          |
| Card catalog     | Set `SCRYDEX_API_KEY` and `SCRYDEX_TEAM_ID` in `.env`, then run `php artisan catalog:sync --no-interaction`. |

### Private shop photos

Store card and inquiry photos on the private `local` disk or a private S3 bucket. The application issues expiring links for originals and thumbnails. With S3, block public access to the bucket and its objects, including through any CDN.

When upgrading an installation that used public local storage, remove the old `public/storage` symlink on **every web host** and remove any web-server alias exposing `storage/app/public`. Check the link target before removing the symlink. Preserve the underlying files. Laravel serves existing local photos recorded on the old disk through signed links. New uploads using `MEDIA_DISK=public` use the private local disk. Deploy the updated configuration and route cache on each host.

## Contributing

Use [GitHub Issues](https://github.com/slabworks/cardsmithos/issues) for bugs and feature proposals. For a bug, include the steps to reproduce it, the expected result, and what happened. Use fictional cards, customers, and submissions when sharing screenshots or logs.

Open a pull request against `main`. Describe the shop workflow affected and include a screenshot for visible changes. **Every feature must have a corresponding automated test that verifies its behavior.** When changing existing behavior, add or update a regression test in the same pull request. The [project rules](AGENTS.md) describe the code conventions. [CONTEXT.md](CONTEXT.md) explains how estimates, waivers, submissions, and repairs fit together.

For a suspected vulnerability, contact a maintainer privately. Keep customer data, portal links, credentials, and vulnerability details out of public issues.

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

## License

CardsmithOS application code is distributed under the [MIT License](LICENSE). Dependencies retain their respective licenses. Community-authored technique guides, third-party card artwork, set logos, and trademarks are outside the application code license.
