# Plan 005: Promote card photos to a full-page studio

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
> **Drift check (run first)**: `git diff --stat ba66bb3..HEAD -- routes/web.php app/Http/Controllers/CardPhotoController.php resources/js/components/submissions/card-photo-manager.tsx resources/js/components/submissions/card-photo-annotator.tsx resources/js/components/submissions/submission-cards.tsx resources/js/pages/submissions/show.tsx tests/Feature/CardPhotoTest.php tests/Feature/CardPhotoMarkTest.php tests/Feature/CardCustomerPhotoTest.php`
> If any in-scope file changed since this plan was written, compare the
> "Current state" excerpts against the live code before proceeding; on a
> mismatch, treat it as a STOP condition.

## Status

- **Priority**: P1
- **Effort**: M
- **Risk**: MED
- **Depends on**: plans/004-submission-bench-workspace.md
- **Category**: direction
- **Planned at**: commit `ba66bb3`, 2026-10-16

## Why this matters

Issue marks on card photos are a flagship feature (welcome page, customer portal). The UI that does that work is three layers deep: cards table → dialog → internal/portal tabs → annotator that replaces the dialog body. On a phone the annotator shares a `92dvh` dialog with a `max-h-40` issue list. This plan lifts the same components onto a full-page studio route so marking issues feels like a tool, not a modal. Upload, delete, and mark endpoints stay exactly as they are.

## Current state

- `resources/js/components/submissions/card-photo-manager.tsx` — `Dialog` + `WorkspaceTabs` (internal / portal) + `CardPhotoAnnotator` when `annotatingId` is set (full file, 170 lines).
- `resources/js/components/submissions/card-photo-annotator.tsx` — keep as-is. `onBack` currently clears `annotatingId`.
- `resources/js/components/submissions/submission-cards.tsx:169-174` — mounts `CardPhotoManager` per row.
- Photo mutations already exist:
    - `POST submissions/{submission}/cards/{card}/photos` (`CardPhotoController@store`)
    - `DELETE .../photos/{media}`
    - `POST/PATCH/DELETE .../photos/{media}/marks`
    - customer-photo store/destroy
- There is **no** GET page for photos today. `routes/web.php` ~130–142 are mutation-only.
- `CardPhotoController.php` today is store/destroy only. Add an `index` (or a dedicated invokable) rather than stuffing HTML into `store`.
- Authorization: same as other card routes — `Gate::authorize('update', $submission)` / `view` on the card. Follow neighboring controllers. Team prefix `{current_team}` already wraps these routes.
- Tests: `tests/Feature/CardPhotoTest.php`, `CardPhotoMarkTest.php`, `CardCustomerPhotoTest.php` cover uploads/marks, not a page.

**Convention:** new Inertia page under `resources/js/pages/submissions/...`. Use `php artisan make:controller` / Wayfinder (run wayfinder generate if the project does that on dump — follow existing `CardPhotoController` imports in TS). Read `.cursor/skills/wayfinder-development/SKILL.md` and `.cursor/skills/inertia-react-development/SKILL.md`. Use `PresentsShopResources::cardPayload` so the page receives the same `Card` shape the table already has.

## Commands you will need

| Purpose                     | Command                                                                                                                                                                                              | Expected on success                                                          |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Make controller (if needed) | `php artisan make:controller CardPhotoPageController --no-interaction`                                                                                                                               | file created; **or** add `index` to `CardPhotoController` if that is cleaner |
| Focused tests               | `php artisan test --compact tests/Feature/CardPhotoTest.php tests/Feature/CardPhotoMarkTest.php tests/Feature/CardCustomerPhotoTest.php tests/Feature/CardTest.php tests/Feature/SubmissionTest.php` | all pass                                                                     |
| Pint                        | `vendor/bin/pint --dirty --format agent`                                                                                                                                                             | exit 0                                                                       |
| PHPStan                     | `composer types:check`                                                                                                                                                                               | exit 0                                                                       |
| Types                       | `npm run types:check`                                                                                                                                                                                | exit 0                                                                       |
| Frontend check              | `npm run check`                                                                                                                                                                                      | exit 0                                                                       |

## Suggested executor toolkit

- `.cursor/skills/laravel-best-practices/SKILL.md` before the new action.
- `.cursor/skills/wayfinder-development/SKILL.md` after adding the named route.
- `.cursor/skills/inertia-react-development/SKILL.md` for the page + breadcrumbs.
- `.cursor/skills/testing-best-practices/SKILL.md` before the new GET tests.
- `search-docs` for Inertia render / Wayfinder if needed.

## Scope

**In scope**:

- `routes/web.php` (one GET route next to the existing photo mutations)
- `app/Http/Controllers/CardPhotoController.php` **or** a new page controller created via Artisan
- `resources/js/pages/submissions/cards/photos.tsx` (create)
- `resources/js/components/submissions/card-photo-manager.tsx` (reuse its inner body; dialog goes away)
- `resources/js/components/submissions/submission-cards.tsx` (Photos control becomes a Link)
- Wayfinder-generated TS if the project regenerates on the route add (do not hand-write `@/routes` if Wayfinder owns it)
- `tests/Feature/CardPhotoTest.php` (GET page + authz)

**Out of scope**:

- Changing mark/upload JSON or controllers' store/update/destroy behavior.
- Rewriting `card-photo-annotator.tsx` (layout tweaks only if the full page gives you height; do not change mark geometry).
- Media conversions / `thumbUrl` (plan 006).
- Customer portal page.
- Query-string deep link to a specific `annotatingId` is allowed but **not required**. Skip it if it adds a day.

## Git workflow

- Stay on the current branch. No worktree. No new branch.
- Do not commit unless the operator asks.
- Do not push.

## Steps

### Step 1: GET route + controller

Add, inside the existing `{current_team}` + auth group, next to the photo mutations:

```php
Route::get('submissions/{submission}/cards/{card}/photos', [CardPhotoController::class, 'index'])
    ->name('submissions.cards.photos.index');
```

If `CardPhotoController` has no `index`, add one. Authorize `view` or `update` on the card the same way `CardController@update` authorizes (read that file; do not invent a new policy).

Render `submissions/cards/photos` with at least:

- `submission` — `submissionSummary($card->submission)` (load customer/waiver if the helper needs it)
- `card` — `cardPayload($card)` after loading `media.marks` and `customerUpdate`
- `customerPhotoKinds` — `CustomerPhotoKind::options()` (or `workflowOptions()` subset)
- `shop` currency is not required unless the page shows fees (it should not)

Load relations before payload helpers. Reuse `PresentsShopResources`.

**Verify**: `php artisan route:list --name=submissions.cards.photos.index` → one GET route. Then write the test in Step 4 before finishing the page if you prefer TDD.

### Step 2: Page = today's dialog body

Create `resources/js/pages/submissions/cards/photos.tsx`.

Move the **non-dialog** body of `CardPhotoManager` here (tabs + annotator + uploading guards). A clean way:

1. Extract `CardPhotoWorkspace` (new file under `components/submissions/`) containing everything currently inside `DialogContent` except the Dialog chrome and the "Done" button.
2. The page renders `Head`, a `Heading` (`{card.name} · Photos`), a back `Button asChild` `Link` to `submissions.show`, then `<CardPhotoWorkspace ... />`.
3. `CardPhotoManager.tsx` is deleted **or** reduced to a re-export that you then stop using. Do not leave a dead dialog.

"Done" on the page is the back link, not a button that sets `open=false`.

Breadcrumbs via `Page.layout` like `submissions/show.tsx`:

`Submissions` → `#id` → `{card.name} photos`

Use Wayfinder `show` / `index` helpers already used on the show page.

Annotator `onBack` still clears `annotatingId` (back to the two tabs). Do not `router.visit` on annotator back.

**Verify**: `npm run types:check` → exit 0.

### Step 3: Cards table Photos control

In `submission-cards.tsx`, replace `<CardPhotoManager ... />` with:

```tsx
<Button variant="outline" size="sm" asChild>
    <Link href={photosIndex.url([slug, submission.id, card.id])}>
        <Images />
        Photos{count > 0 ? ` (${count})` : ''}
        {openIssues > 0 ? ` · ${openIssues} open` : ''}
    </Link>
</Button>
```

Reuse the `openIssueCount` helper (move it to the workspace module or a tiny `photo-counts.ts` so the table can compute counts from `card.photos` / `card.customerUpdate.photos` already on the payload).

**Verify**: `npm run types:check` && `npm run check` → exit 0.

### Step 4: Tests

Add to `tests/Feature/CardPhotoTest.php` (same factories as existing photo tests):

1. Teammate can `GET` the photos page (`assertInertia` component `submissions/cards/photos`, `where('card.id', $card->id)`, `has('card.photos')`).
2. Other-team user gets 403/404 (match whatever `CardController` show-adjacent routes use — read `CardTest` / existing photo destroy tests for the forbidden pattern).
3. Guest is redirected to login.

Do **not** re-test upload/mark; those files already do.

**Verify**: `php artisan test --compact tests/Feature/CardPhotoTest.php tests/Feature/CardPhotoMarkTest.php tests/Feature/CardCustomerPhotoTest.php tests/Feature/CardTest.php` → all pass.

### Step 5: Format

**Verify**: `vendor/bin/pint --dirty --format agent` → exit 0. `composer types:check` → exit 0.

## Test plan

- New GET/authz cases in `tests/Feature/CardPhotoTest.php`.
- Pattern: existing tests in that file and `tests/Feature/CardTest.php`.
- Verification: commands in the table.

## Done criteria

- [ ] Named GET route `submissions.cards.photos.index` exists
- [ ] Inertia page `submissions/cards/photos` renders the current photo workspace (tabs + annotator) without a Dialog
- [ ] Cards table Photos control is a Link to that page
- [ ] `CardPhotoManager` dialog is gone (file deleted or no longer imported)
- [ ] Upload / mark / delete endpoints and tests still pass unchanged
- [ ] `php artisan test --compact tests/Feature/CardPhotoTest.php tests/Feature/CardPhotoMarkTest.php tests/Feature/CardCustomerPhotoTest.php tests/Feature/CardTest.php tests/Feature/SubmissionTest.php` exits 0
- [ ] `vendor/bin/pint --dirty --format agent` exits 0
- [ ] `composer types:check` exits 0
- [ ] `npm run types:check` and `npm run check` exit 0
- [ ] `plans/README.md` status row for 005 updated

## STOP conditions

Stop and report back (do not improvise) if:

- Card route-model binding does not already scope `{card}` to the submission (check existing photo controller). If cards from other submissions resolve, stop — do not invent scoping; report.
- Wayfinder does not generate the new route helper after you add it. Run whatever this repo already uses (do not add a new codegen script). If generation is manual and missing, report.
- You believe the annotator must be rewritten for the page to work. It must not. Only the shell changes.
- A step's verification fails twice after a reasonable fix attempt.

## Maintenance notes

- Plan 006 will add `thumbUrl` on each photo. The studio should keep using the original `url` for the annotator canvas (pixel-accurate marks). Grids use thumbs.
- Reviewer: uploading from the studio should `preserveScroll` the same way today's components do — do not lose the annotator state on a full visit if the existing code already used `router` form helpers.
- Deep-linking `?photo=` can be a later add.
