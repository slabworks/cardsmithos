# Plan 001: Close the waiver hole on customer reassign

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
> **Drift check (run first)**: `git diff --stat ba66bb3..HEAD -- app/Http/Requests/UpdateSubmissionRequest.php app/Http/Controllers/CardController.php tests/Feature/SubmissionTest.php tests/Feature/CardTest.php`
> If any in-scope file changed since this plan was written, compare the
> "Current state" excerpts against the live code before proceeding; on a
> mismatch, treat it as a STOP condition.

## Status

- **Priority**: P1
- **Effort**: S
- **Risk**: MED
- **Depends on**: none
- **Category**: bug
- **Planned at**: commit `ba66bb3`, 2026-10-16

## Why this matters

Work cannot start without a signed service waiver. That rule is enforced when the shop changes **submission status** or **card status**. It is **not** enforced when the shop reassigns the submission to a different customer. An in-progress job can be pointed at a customer with no waiver while cards stay non-pending. The bench UI then lies ("waiver signed" flips false, cards still look active). This plan closes that hole and adds a matching guard inside `startWorkIfNeeded` so a future caller cannot promote a pending submission without coverage.

## Current state

- `app/Http/Requests/UpdateSubmissionRequest.php` — validates `customer_id` / `status` / `notes`. Waiver check runs only when `status` is present.
- `app/Http/Controllers/SubmissionController.php` — `update()` applies `$request->validated()` wholesale (line 127).
- `app/Http/Controllers/CardController.php` — `startWorkIfNeeded()` promotes a pending submission to `InProgress` when the card status requires a waiver, with no `hasSignedWaiver()` call (lines 96–100). Card create/update requests already block that card status; this is defense-in-depth.
- `app/Enums/SubmissionStatus.php` — `requiresSignedWaiver()` is true for `in_progress` and `complete`.
- `tests/Feature/SubmissionTest.php` — covers status transitions, not customer swap.

Excerpt, `UpdateSubmissionRequest::withValidator` today:

```php
$status = SubmissionStatus::tryFrom((string) $this->input('status'));

if ($status?->requiresSignedWaiver() && ! $submission->hasSignedWaiver()) {
    $validator->errors()->add('status', 'The customer must sign the service waiver before work can start.');
}
```

`hasSignedWaiver()` is on the **current** customer. After a `customer_id` change, that method is the wrong customer unless you re-check the **incoming** customer.

Excerpt, `CardController::startWorkIfNeeded` today:

```php
if ($submission->status === SubmissionStatus::Pending && $card->status->requiresSignedWaiver()) {
    $submission->update(['status' => SubmissionStatus::InProgress]);
}
```

**Convention to match:** existing waiver messages and Pest style in `tests/Feature/SubmissionTest.php` (factory `withSignedWaiver()` / `withWaiver()`, `assertSessionHasErrors('status')`). Read `.cursor/skills/testing-best-practices/SKILL.md` before writing tests. Use factories, not hand-rolled graphs.

## Commands you will need

| Purpose       | Command                                                                                  | Expected on success     |
| ------------- | ---------------------------------------------------------------------------------------- | ----------------------- |
| Focused tests | `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CardTest.php` | all pass                |
| Pint          | `vendor/bin/pint --dirty --format agent`                                                 | rewritten files, exit 0 |
| PHPStan       | `composer types:check`                                                                   | exit 0                  |

## Suggested executor toolkit

- Read `.cursor/skills/testing-best-practices/SKILL.md` and `rules/endpoint-tests.md` before the new tests.
- Use `search-docs` for Form Request `after` validation / `Validator` if the API is unclear (`packages`: `laravel/framework`).

## Scope

**In scope**:

- `app/Http/Requests/UpdateSubmissionRequest.php`
- `app/Http/Controllers/CardController.php`
- `tests/Feature/SubmissionTest.php`
- `tests/Feature/CardTest.php` (only if you add a `startWorkIfNeeded` regression; prefer SubmissionTest + existing CardTest if a card-status path already covers it)

**Out of scope**:

- Waiver signing concurrency (`WaiverController`).
- Portal token expiry.
- Any change to `hasSignedWaiver()` semantics.
- Frontend copy or disabled status options (already correct for the current customer).
- Resetting an in-progress submission back to pending automatically. **Reject the save** instead.

## Git workflow

- Stay on the current branch. No worktree. No new branch.
- Do not commit unless the operator asks. If they do, match recent style: sentence, what changed and why (example from log: `Show this month's dashboard revenue net of shipping.`).
- Do not push.

## Steps

### Step 1: Resolve the _incoming_ customer in `UpdateSubmissionRequest`

In `withValidator`, after the existing status check, add a second check:

1. Resolve the customer that will own the submission after this request:
    - If `customer_id` is present and valid, load that `Customer` (team-scoped; the `exists` rule already constrains `team_id`).
    - Otherwise use `$submission->customer` (or `$submission->hasSignedWaiver()` as today).
2. Resolve the status that will apply after this request:
    - If `status` is present, use that enum.
    - Otherwise use `$submission->status`.
3. If that status `requiresSignedWaiver()` and the incoming customer does **not** have a signed waiver, add an error on `customer_id` when `customer_id` was in the request, otherwise keep the existing `status` error.

Do **not** silently change `status` back to pending. Shops correcting a typo on a pending submission (unsigned → unsigned) must still succeed. Shops moving an in-progress job onto an unsigned customer must fail.

Suggested error string (match voice of the existing status error):

`The new customer must sign the service waiver before they can take over a submission that is in progress or complete.`

Use `$submission->fresh()` only if you need relations you did not load; prefer `Customer::query()->where('team_id', $team->id)->find(...)` plus the customer's `hasSignedWaiver()` / `currentWaiver` relationship — check `Customer` for the existing helper and use it.

**Verify**: `php artisan test --compact tests/Feature/SubmissionTest.php` → existing tests still pass (you have not added the new one yet; this is a sanity compile/load check). If the file does not parse, fix it.

### Step 2: Guard `startWorkIfNeeded`

In `CardController::startWorkIfNeeded`, require a signed waiver before promoting:

```php
if (
    $submission->status === SubmissionStatus::Pending
    && $card->status->requiresSignedWaiver()
    && $submission->hasSignedWaiver()
) {
    $submission->update(['status' => SubmissionStatus::InProgress]);
}
```

Do not add a new HTTP error here. Card requests already validate status. This only prevents a silent promote.

**Verify**: `php artisan test --compact tests/Feature/CardTest.php` → all pass.

### Step 3: Tests

Add to `tests/Feature/SubmissionTest.php`, same style as `a submission cannot move into progress until the waiver is signed`:

1. **Reassign in-progress submission to unsigned customer fails.** Team has customer A (signed waiver) with an `in_progress` submission, and customer B (unsigned or no waiver). `PATCH` with `customer_id` = B. `assertSessionHasErrors('customer_id')`. Submission `customer_id` and status unchanged.
2. **Reassign pending submission to unsigned customer succeeds.** Pending + unsigned target is allowed (work has not started).
3. **Reassign in-progress submission to another signed customer succeeds.**

Use `Customer::factory()->for($team)`, `ServiceWaiver::factory()->forCustomer($customer)->signed()`, and `Submission::factory()->for($team)->for($customer)` / `withSignedWaiver()` the way neighboring tests do. Do not invent new factory states.

Optional CardTest: update a pending card to `in_progress` without a waiver still errors on `status` (likely already exists — if it does, do not duplicate).

**Verify**: `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CardTest.php` → all pass, including the 2–3 new tests.

### Step 4: Format

**Verify**: `vendor/bin/pint --dirty --format agent` → exit 0.

## Test plan

- New cases listed in Step 3, in `tests/Feature/SubmissionTest.php`.
- Pattern: `tests/Feature/SubmissionTest.php` lines 114–161.
- Cover the failure mode (in-progress + unsigned target) and the two legitimate reassigns.
- Verification: `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CardTest.php` → all pass.

## Done criteria

- [ ] Reassigning an in-progress/complete submission to a customer without a signed waiver is rejected on `customer_id`
- [ ] Pending reassign to an unsigned customer still works
- [ ] `startWorkIfNeeded` will not promote without `hasSignedWaiver()`
- [ ] `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CardTest.php` exits 0
- [ ] `vendor/bin/pint --dirty --format agent` exits 0
- [ ] No files outside the in-scope list are modified (`git status`)
- [ ] `plans/README.md` status row for 001 updated

## STOP conditions

Stop and report back (do not improvise) if:

- The excerpts above no longer match the files (drift).
- `Customer::hasSignedWaiver()` does not exist or is not safe to call on a freshly loaded customer (missing `currentWaiver` / similar). Report the actual API.
- Closing the hole appears to require changing `Submission::hasSignedWaiver()` globally.
- A step's verification fails twice after a reasonable fix attempt.

## Maintenance notes

- Any new "start work" path (imports, bulk status, jobs) must call the same waiver helpers. Do not reimplement the check in a controller.
- Reviewer: confirm we **reject** the reassign rather than auto-downgrading status. Auto-downgrade would hide a shop mistake.
- Follow-up (not this plan): if shops need an explicit "override / courtesy job" later, that is a product flag, not a silent skip.
