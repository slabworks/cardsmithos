# Plan 003: Cut Inertia payload waste on hot paths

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
> **Drift check (run first)**: `git diff --stat ba66bb3..HEAD -- app/Concerns/HasTeams.php app/Http/Controllers/SubmissionController.php app/Http/Controllers/CustomerController.php app/Http/Controllers/TodoController.php app/Http/Middleware/HandleInertiaRequests.php resources/js/components/submissions/submission-details.tsx resources/js/pages/customers/show.tsx resources/js/types/shop.ts tests/Feature/CustomerTest.php tests/Feature/TodoTest.php tests/Feature/SubmissionTest.php`
> If any in-scope file changed since this plan was written, compare the
> "Current state" excerpts against the live code before proceeding; on a
> mismatch, treat it as a STOP condition.

## Status

- **Priority**: P1
- **Effort**: M
- **Risk**: MED
- **Depends on**: none
- **Category**: perf
- **Planned at**: commit `ba66bb3`, 2026-10-16

## Why this matters

Every authenticated Inertia visit shares `teams` via `HandleInertiaRequests`. That path loads the user's teams, then calls `teamRole()` once per team — and `teamRole()` issues a fresh `team_members` query each time. A user in T shops pays 1+T membership queries before the page even starts. Separately, opening one submission downloads the **entire** customer roster just to populate a details dropdown, customer show loads every submission/waiver the person has ever had, and the to-dos page loads every completed to-do forever. These are the pages shops live on. This plan cuts that waste without changing public JSON field names shops already see.

## Current state

- `app/Concerns/HasTeams.php`
    - `teams()` already `withPivot(['role'])` (lines 25–29).
    - `toUserTeams()` (136–143) maps each team through `toUserTeam()`.
    - `toUserTeam()` (148–150) calls `teamRole()`.
    - `teamRole()` (123–128) always queries `teamMemberships()->where('team_id', …)->first()`.
    - `Membership.role` is cast to `TeamRole` (`app/Models/Membership.php:66`).
- `app/Http/Middleware/HandleInertiaRequests.php:48-49` — every request evaluates `currentTeam` and `teams` closures.
- `app/Http/Controllers/SubmissionController.php:118` — show always spreads `'customers' => $this->customerOptions($current_team)`.
- `customerOptions()` (148–160) is an unbounded `get()` of every team customer + `currentWaiver`.
- Only consumer of that list on show is `resources/js/components/submissions/submission-details.tsx:86` (`customers.map`).
- `app/Http/Controllers/CustomerController.php:78-104` — show eager-loads all `serviceWaivers` and all `submissions`; `tests/Feature/CustomerTest.php:273` asserts `has('submissions', 1)` as a **flat** array.
- `app/Http/Controllers/TodoController.php:23-41` — open + completed both `get()`, concatenated. `tests/Feature/TodoTest.php` asserts `has('todos', 3)` / `has('todos', 6)` including one completed row. **Do not change the `todos` prop shape.** Cap completed only.
- `resources/js/types/shop.ts:325` — `customers: CustomerOption[]` required on `SubmissionWorkspaceProps`.
- `resources/js/components/pagination.tsx` — existing paginator UI. Use it on customer show.

**Convention:** Inertia v3 deferred/optional props. This app is on Inertia 3 (`composer.json` `inertiajs/inertia-laravel: ^3.0`). Read `.cursor/skills/inertia-react-development/SKILL.md` and run `search-docs` for `Inertia::defer` / deferred props testing (`packages`: `inertiajs/inertia-laravel`) **before** writing the show-page change. Do not guess the test assertion.

Do **not** rewrite `DashboardController::netRevenueBetween`. That math is intentionally sequential and just shipped.

## Commands you will need

| Purpose       | Command                                                                                                                                                                                  | Expected on success |
| ------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| Focused tests | `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CustomerTest.php tests/Feature/TodoTest.php tests/Feature/DashboardTest.php tests/Feature/Teams/TeamTest.php` | all pass            |
| Pint          | `vendor/bin/pint --dirty --format agent`                                                                                                                                                 | exit 0              |
| PHPStan       | `composer types:check`                                                                                                                                                                   | exit 0              |
| Types         | `npm run types:check`                                                                                                                                                                    | exit 0              |

## Suggested executor toolkit

- `.cursor/skills/inertia-react-development/SKILL.md` for deferred props + empty/skeleton states.
- `.cursor/skills/testing-best-practices/SKILL.md` before tests.
- `search-docs` queries: `["deferred props", "optional props", "inertia testing deferred"]`.

## Scope

**In scope**:

- `app/Concerns/HasTeams.php`
- `app/Http/Controllers/SubmissionController.php` (`show` / `customerOptions` only)
- `app/Http/Controllers/CustomerController.php` (`show` only)
- `app/Http/Controllers/TodoController.php` (`index` query only)
- `resources/js/components/submissions/submission-details.tsx`
- `resources/js/types/shop.ts` (`SubmissionWorkspaceProps.customers` optional)
- `resources/js/pages/customers/show.tsx`
- `tests/Feature/CustomerTest.php` (paginator assertion)
- `tests/Feature/SubmissionTest.php` (only if you add a deferred/customers assertion)

**Out of scope**:

- `DashboardController` revenue queries.
- `PaymentController` aggregates / new indexes.
- Stripping photo/mark arrays from `cardPayload` (plan 005/006).
- Changing `todos` from a single array to two props.
- New npm/composer packages.
- HandleInertiaRequests share keys (keep `teams` / `currentTeam` names).

## Git workflow

- Stay on the current branch. No worktree. No new branch.
- Do not commit unless the operator asks.
- Do not push.

## Steps

### Step 1: Stop re-querying memberships

In `HasTeams::teamRole`, if `teamMemberships` is loaded, read from the collection. Otherwise keep the existing query.

```php
public function teamRole(Team $team): ?TeamRole
{
    if ($this->relationLoaded('teamMemberships')) {
        return $this->teamMemberships->firstWhere('team_id', $team->id)?->role;
    }

    return $this->teamMemberships()
        ->where('team_id', $team->id)
        ->first()
        ?->role;
}
```

In `toUserTeams`, load memberships once before mapping:

```php
$this->loadMissing('teamMemberships');
```

If a team from `teams()->get()` has pivot `role` and memberships are not loaded, you **may** also read `$team->pivot->role` — but pivot role is a raw string unless you cast it. Prefer the memberships collection (`TeamRole` already cast). Do not break `toUserTeam($this->currentTeam)` (BelongsTo, no pivot): `loadMissing` + `teamRole` covers it.

**Verify**: `php artisan test --compact tests/Feature/DashboardTest.php tests/Feature/Teams/TeamTest.php` → all pass. Team switcher / role labels must still appear.

### Step 2: Defer the customer roster on submission show

In `SubmissionController::show`, replace eager `'customers' => $this->customerOptions($current_team)` with Inertia v3 `Inertia::defer(...)` (or `Inertia::optional(...)` **only if** docs say defer is wrong here). First paint of Cards must not wait on the full CRM.

`customerOptions()` itself stays as-is (still used by `create()`).

Frontend:

1. `SubmissionWorkspaceProps.customers` becomes optional (`customers?: CustomerOption[]`).
2. `SubmissionDetails` must not crash when `customers` is missing/empty. While empty, render a disabled `<NativeSelect>` with the **current** customer only (`<option value={customer.id}>{customer.name}</option>`). When `customers` arrives, render the full list as today.
3. Per Inertia React skill: deferred props need a pulsing/skeleton empty state. A disabled select plus `className="animate-pulse"` on the field (or a one-line skeleton) is enough. Do not add a new dependency.

**Verify**: `php artisan test --compact tests/Feature/SubmissionTest.php` → existing show assertions still pass (`the submission page includes cards...` does not require `customers`). Then `npm run types:check`.

If `search-docs` shows a first-class way to assert deferred props in Pest, add one test that the deferred payload includes the team's customers. If it does not, skip that test and say so in the PR/status note.

### Step 3: Paginate customer show submissions

In `CustomerController::show`:

- Keep `currentWaiver` and a reasonable waiver history (`latest()->limit(20)` is enough; waivers are not the unbounded problem).
- Paginate submissions (`latest()`, `withCount('cards')`, `paginate(20)->withQueryString()`).
- Map through the paginator (`->through(...)`) so each row keeps the same keys: `id`, `status`, `statusLabel`, `statusColor`, `cardsCount`, `createdAt`.

Update `resources/js/pages/customers/show.tsx`:

- Prop `submissions` becomes `Paginated<SubmissionRow>`.
- Table iterates `submissions.data`.
- Render `<Pagination paginator={submissions} />` under the table (same component as customers index).

Update `tests/Feature/CustomerTest.php` `a teammate can view a customer with their submissions`:

```php
->has('submissions.data', 1)
```

(and `has('waivers', 0)` can stay if waivers remain a plain array).

**Verify**: `php artisan test --compact tests/Feature/CustomerTest.php` → all pass.

### Step 4: Cap completed to-dos

In `TodoController::index`, keep the open query unbounded (open lists stay small). Add `->limit(50)` to the completed query. Keep concatenating into `todos`. Do **not** change `todos/index.tsx`.

`TodoTest` uses at most one completed row. Do not update those assertions.

**Verify**: `php artisan test --compact tests/Feature/TodoTest.php` → all pass.

### Step 5: Format and types

**Verify**: `vendor/bin/pint --dirty --format agent` → exit 0. `composer types:check` → exit 0. `npm run types:check` → exit 0.

## Test plan

- Customer show paginator assertion update (required).
- Optional: deferred customers assertion if the Inertia testing API is documented.
- Do not add query-count tests (flaky). The memberships fix is structural.
- Pattern: `tests/Feature/CustomerTest.php` / `tests/Feature/SubmissionTest.php`.
- Verification: the test command in the table.

## Done criteria

- [ ] `teamRole` uses the loaded `teamMemberships` collection when present
- [ ] `toUserTeams` calls `loadMissing('teamMemberships')`
- [ ] Submission show does not block first paint on the full customer roster
- [ ] `SubmissionDetails` works when `customers` is missing (current customer only)
- [ ] Customer show submissions are paginated (20) and the page uses `Pagination`
- [ ] Completed to-dos are limited to 50; `todos` prop shape unchanged
- [ ] `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CustomerTest.php tests/Feature/TodoTest.php tests/Feature/DashboardTest.php tests/Feature/Teams/TeamTest.php` exits 0
- [ ] `vendor/bin/pint --dirty --format agent` exits 0
- [ ] `composer types:check` exits 0
- [ ] `npm run types:check` exits 0
- [ ] No files outside the in-scope list are modified
- [ ] `plans/README.md` status row for 003 updated

## STOP conditions

Stop and report back (do not improvise) if:

- `Membership.role` / pivot role is not a `TeamRole` and casting it yourself would change stored values.
- Inertia 3 in this app does not support `Inertia::defer` the way docs describe (version mismatch). Report the actual API from `search-docs` / the installed package.
- Customer show tests cover more `submissions.*` keys than `has('submissions', 1)` and pagination would break them in a way you cannot update locally.
- You think you need to change `netRevenueBetween` or payment aggregates. You must not.
- A step's verification fails twice after a reasonable fix attempt.

## Maintenance notes

- Plan 004 will put Details in a collapsible. Keep the deferred `customers` prop — the collapsible should still work when the list arrives late.
- If a shop hits 50+ completed to-dos and complains, add a "completed" paginator then; do not do it now.
- Reviewer: confirm team switcher still shows role labels for multi-team users.
