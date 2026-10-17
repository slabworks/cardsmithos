# Plan 006: Serve card photo thumbnails, not originals

> **Executor instructions**: Follow this plan step by step. Run every
> verification command and confirm the expected result before moving to the
> next step. If anything in the "STOP conditions" section occurs, stop and
> report — do not improvise. When done, update the status row for this plan
> in `plans/README.md` — unless a reviewer dispatched you and told you they
> maintain the index.
>
> **Operator constraint**: stay on the current git branch. Do not create a
> worktree or a new branch. Do not commit or push unless the operator asks.
>
> **Drift check (run first)**: `git diff --stat ba66bb3..HEAD -- app/Models/Card.php app/Http/Controllers/Concerns/PresentsShopResources.php resources/js/components/submissions/card-photos.tsx resources/js/components/submissions/card-customer-photos.tsx resources/js/components/submissions/card-photo-annotator.tsx resources/js/pages/portal/show.tsx resources/js/types/shop.ts tests/Feature/CardPhotoTest.php tests/Feature/CustomerPortalTest.php`
> If any in-scope file changed since this plan was written, compare the
> "Current state" excerpts against the live code before proceeding; on a
> mismatch, treat it as a STOP condition.

## Status

- **Priority**: P2
- **Effort**: M
- **Risk**: MED
- **Depends on**: plans/005-photo-studio-page.md
- **Category**: perf
- **Planned at**: commit `ba66bb3`, 2026-10-16

## Why this matters

Card grids and the customer portal load whatever the shop uploaded — `config/media-library.php` allows files up to 10MB — because `Card` never registers Spatie conversions and `PresentsShopResources::cardPhotoUrl` always points at the original. A submission with 20 cards × 2 photos is a multi-hundred-megabyte Inertia page. Marks need the original (geometry is in image space). Thumbnails do not. This plan adds `thumb` / `preview` conversions and ships both URLs.

## Current state

- `app/Models/Card.php:91-102` — `registerMediaCollections()` only. No `registerMediaConversions`.
- Collections: `Card::PHOTOS_COLLECTION = 'photos'`, `Card::CUSTOMER_PHOTOS_COLLECTION = 'customer_photos'`.
- `app/Http/Controllers/Concerns/PresentsShopResources.php:180-224` — each photo payload is `id`, `name`, `url`, `size` (+ `kind` / `marks`). `cardPhotoUrl()` uses `getTemporaryUrl()` when the disk supports it, else `getUrl()`.
- `resources/js/components/submissions/card-photos.tsx` — `<img src={photo.url}>` (around lines 40–44 per the audit; confirm before editing).
- Portal uses the same `url` via `portalCardPayload` → `customerUpdate.photos`.
- `resources/js/types/shop.ts` — photo type lives next to `Card`; find the `CardPhoto` (or equivalent) interface and add `thumbUrl`.
- Existing media on disk will **not** have conversions until regenerated. Grids must fall back to `url` when `thumbUrl` is null/empty so old photos still render.

**Convention:** Spatie Media Library v11 (`spatie/laravel-medialibrary` in `composer.json`). Read `config/media-library.php` for queue / disk before choosing sync vs queued conversions. Use `search-docs` if you need the v11 conversion API (`packages` not applicable — this is Spatie; read the installed package's `registerMediaConversions` signature in vendor or official docs). Do not add a new image library.

## Commands you will need

| Purpose       | Command                                                                                                                                                                       | Expected on success |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| Focused tests | `php artisan test --compact tests/Feature/CardPhotoTest.php tests/Feature/CardCustomerPhotoTest.php tests/Feature/CardPhotoMarkTest.php tests/Feature/CustomerPortalTest.php` | all pass            |
| Pint          | `vendor/bin/pint --dirty --format agent`                                                                                                                                      | exit 0              |
| PHPStan       | `composer types:check`                                                                                                                                                        | exit 0              |
| Types         | `npm run types:check`                                                                                                                                                         | exit 0              |

## Suggested executor toolkit

- `.cursor/skills/laravel-best-practices/SKILL.md`
- `.cursor/skills/testing-best-practices/SKILL.md`
- Spatie Media Library v11 `registerMediaConversions` docs (do not copy v9 queued-vs-non-queued blindly).

## Scope

**In scope**:

- `app/Models/Card.php` (`registerMediaConversions`)
- `app/Http/Controllers/Concerns/PresentsShopResources.php` (`cardPhotos` / `cardPhotoUrl`)
- Photo TypeScript types in `resources/js/types/shop.ts`
- Grid `<img>` tags in internal + customer photo components (and portal if it has its own `<img>`)
- Annotator: **keep `photo.url`** (original) for the canvas
- Tests that assert photo `url` still exists (add `thumbUrl` as optional)

**Out of scope**:

- Running `php artisan media-library:regenerate` against a production disk from this plan. Mention it in the maintenance note for the operator.
- Changing mark geometry, signed-URL lifetime, or disk (`MEDIA_DISK`).
- Adding Glide/Intervention config beyond what Spatie already uses.
- Dashboard or list pages (they do not show photos).
- New migrations.

## Git workflow

- Stay on the current branch. No worktree. No new branch.
- Do not commit unless the operator asks.
- Do not push.

## Steps

### Step 1: Register conversions on `Card`

Add `registerMediaConversions(?Media $media = null): void` (match the installed Spatie signature exactly — read the `HasMedia` / `InteractsWithMedia` method before writing).

Register two conversions, applied to both collections:

- `thumb` — max width 400px, reasonable quality (e.g. 75), `nonQueued()` **only if** the test suite / local disk would otherwise require a worker to see URLs. If `config/media-library.php` already queues conversions and tests fake/sync the queue, follow that. Prefer queued in production; if tests need the conversion present, use `Bus::fake()` or Spatie's documented sync test approach. If that is unclear, `nonQueued()` is acceptable for both conversions — report which you chose.
- `preview` — max width 1200px. Optional for this plan; if you add it, do not use it in the annotator (annotator stays on original).

Do not perform conversions on HEIC if the installed image driver cannot — if `registerMediaCollections` accepts HEIC and conversions fail, STOP and report rather than dropping HEIC from the collection.

**Verify**: `composer types:check` → exit 0.

### Step 2: Add `thumbUrl` to the payload

In `cardPhotos()`, keep `url` as the original (today's `cardPhotoUrl($media)`). Add:

```php
'thumbUrl' => $this->cardPhotoConversionUrl($media, 'thumb') ?? $this->cardPhotoUrl($media),
```

`cardPhotoConversionUrl` should:

1. Return null if the conversion has not been generated yet (`hasGeneratedConversion('thumb')` or the v11 equivalent — verify on the installed `Media` model).
2. If present, use a temporary URL when the disk provides them (same as `cardPhotoUrl`), else `getUrl('thumb')`.

Never throw if the conversion is missing — fallback to original.

**Verify**: existing photo tests still pass (`php artisan test --compact tests/Feature/CardPhotoTest.php tests/Feature/CustomerPortalTest.php`). If a test asserts an exact keys list, add `thumbUrl`.

### Step 3: Grids use `thumbUrl`

TypeScript photo type: `url: string; thumbUrl?: string`.

Internal grid, customer-photo grid, and portal thumbnails: `src={photo.thumbUrl ?? photo.url}`. Annotator canvas and any "open original" path: `photo.url` only.

**Verify**: `npm run types:check` → exit 0.

### Step 4: Tests

Prefer extending an existing upload test in `CardPhotoTest.php`: after storing a photo, `GET` the submission show **or** the new photos page (plan 005) and assert each photo has non-empty `url` and `thumbUrl` strings.

If conversions are `nonQueued()`, this is straightforward. If queued, process the queue in the test the way other jobs are processed in this repo (`Queue::fake` is wrong here — you want the conversion to run, or you assert the fallback equals `url`).

Portal test: customer-visible photos still have a fetchable `url`; `thumbUrl` may equal `url` when unconverted.

**Verify**: `php artisan test --compact tests/Feature/CardPhotoTest.php tests/Feature/CardCustomerPhotoTest.php tests/Feature/CardPhotoMarkTest.php tests/Feature/CustomerPortalTest.php` → all pass.

### Step 5: Format

**Verify**: `vendor/bin/pint --dirty --format agent` → exit 0.

## Test plan

- Extend `tests/Feature/CardPhotoTest.php` as in Step 4.
- Pattern: existing upload + Inertia assertions in that file and `CustomerPortalTest.php`.
- Do not add a live HTTP fetch of the S3 URL.

## Done criteria

- [ ] `Card::registerMediaConversions` defines a `thumb` conversion
- [ ] Photo payloads include `url` (original) and `thumbUrl` (thumb or fallback)
- [ ] Grids/portal thumbs use `thumbUrl`; annotator uses `url`
- [ ] Missing conversions do not 500
- [ ] The four photo/portal test files above pass
- [ ] `vendor/bin/pint --dirty --format agent` exits 0
- [ ] `composer types:check` exits 0
- [ ] `npm run types:check` exits 0
- [ ] `plans/README.md` status row for 006 updated

## STOP conditions

Stop and report back (do not improvise) if:

- The installed Spatie version's conversion API does not match what you expected (method missing, `Media` type mismatch). Do not downgrade/upgrade the package.
- HEIC conversions fail in tests. Do not remove HEIC from accepted mime types without asking.
- Generating temporary URLs for conversions 500s on the local disk used in tests. Fall back to `getUrl('thumb')` or original; if both fail, stop.
- You think you need a migration or a new disk. You do not.
- A step's verification fails twice after a reasonable fix attempt.

## Maintenance notes

- Operator should run `php artisan media-library:regenerate --only=thumb` (confirm the exact flag in the installed version) on environments that already have photos, after deploy.
- Reviewer: signed URL lifetime for thumbs should match originals (`media-library.temporary_url_default_lifetime`).
- Marks stay in original-image coordinates. Never draw marks on a stretched thumb without converting geometry.
