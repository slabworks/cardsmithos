# Plan 002: Instant list filters, shared table, shop chrome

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
> **Drift check (run first)**: `git diff --stat ba66bb3..HEAD -- resources/js/pages/submissions/index.tsx resources/js/pages/dashboard.tsx resources/js/pages/customers/index.tsx resources/js/pages/waivers/index.tsx resources/js/pages/submissions/show.tsx resources/js/components/nav-main.tsx resources/js/components/submissions/submission-cards.tsx resources/js/hooks/use-flash-toast.ts`
> If any in-scope file changed since this plan was written, compare the
> "Current state" excerpts against the live code before proceeding; on a
> mismatch, treat it as a STOP condition.

## Status

- **Priority**: P1
- **Effort**: M
- **Risk**: LOW
- **Depends on**: none
- **Category**: direction
- **Planned at**: commit `ba66bb3`, 2026-10-16

## Why this matters

Shop lists still work like 2005 search forms: type, click Filter, wait. The dashboard and submissions index duplicate the same table with different waiver badges. The sidebar still says "Platform". Copying a portal link only flips a button label. None of this is broken. All of it makes a production shop OS feel like a starter kit. This plan makes the daily list surfaces instant and visually one product, without touching backend query contracts.

## Current state

- `resources/js/pages/submissions/index.tsx` — `Form` GET with `preserveState` + `replace`, but submit is a **Filter** button (lines 57–93). Waiver cell uses amber "Awaiting signature" + icon (lines 163–176).
- `resources/js/pages/dashboard.tsx` — near-copy of that table; waiver cell is a plain "Unsigned" outline badge (lines 221–298).
- `resources/js/pages/customers/index.tsx` — search requires a **Search** button (lines 48–65). No Clear control.
- `resources/js/pages/waivers/index.tsx` — Filter button, `filtering` is computed (line 34), **no Clear** (lines 53–85).
- `resources/js/components/nav-main.tsx:17` — `<SidebarGroupLabel>Platform</SidebarGroupLabel>`.
- `resources/js/pages/submissions/show.tsx` — `CopyPortalLinkButton` (lines 166–182) uses local `copied` state, no toast.
- `resources/js/hooks/use-flash-toast.ts` — Sonner only listens for server `flash.toast`. Client actions never toast.
- `resources/js/components/submissions/submission-cards.tsx` — empty state has **no** `action` (lines 104–109); Add card lives only in the header.
- No debounce hook exists under `resources/js/hooks`.
- Index backends already accept `search` / `status` / `package_code` query params (`SubmissionController::index`, `CustomerController::index`, `ServiceWaiverController`). **Do not change PHP.**

**Convention to match:** Inertia pages already use Wayfinder (`index.form.get(slug)`), `EmptyState`, `ClickableTableRow`, `TableOpenCell`, `Pagination`. Keep `NativeSelect` (do not migrate to Radix Select). Keep Tailwind token classes already used on these pages (`text-muted-foreground`, `rounded-xl border`). Read `.cursor/skills/inertia-react-development/SKILL.md` before writing client visits.

Exemplar toast: server flashes already call `toast[data.type](data.message)` via `useFlashToast`. Client toasts should call `toast.success(...)` from `sonner` the same way.

## Commands you will need

| Purpose             | Command                                                                                                                                                   | Expected on success |
| ------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| Types               | `npm run types:check`                                                                                                                                     | exit 0              |
| Frontend check      | `npm run check`                                                                                                                                           | exit 0              |
| Existing list tests | `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CustomerTest.php tests/Feature/WaiverTest.php tests/Feature/DashboardTest.php` | all pass            |

## Suggested executor toolkit

- Activate / read `.cursor/skills/inertia-react-development/SKILL.md` (visits, `preserveState`, `preserveScroll`, `replace`).
- `search-docs` for Inertia v3 `router.get` / `Form` if needed (`packages`: `inertiajs/inertia-laravel`, `@inertiajs/react`).

## Scope

**In scope**:

- `resources/js/hooks/use-debounced-visit.ts` (create)
- `resources/js/components/list-filters.tsx` (create) — only if it stays small; otherwise inline the hook on each page
- `resources/js/components/submissions/submissions-table.tsx` (create)
- `resources/js/pages/submissions/index.tsx`
- `resources/js/pages/dashboard.tsx`
- `resources/js/pages/customers/index.tsx`
- `resources/js/pages/waivers/index.tsx`
- `resources/js/components/nav-main.tsx`
- `resources/js/pages/submissions/show.tsx` (`CopyPortalLinkButton` only)
- `resources/js/components/submissions/submission-cards.tsx` (empty-state `action` only)
- `resources/js/components/submissions/submission-details.tsx` (optional: toast on `recentlySuccessful` — only if it is a 5-line change)

**Out of scope**:

- Payments index filters (already a dedicated filter panel; do not restyle it here).
- Expenses / todos filters.
- Radix Select migration.
- `neutral-*` token sweep.
- Deleting `app-header-layout` / starter-kit leftovers.
- Any PHP / route / query-param rename.
- Plan 004 bench layout.

## Git workflow

- Stay on the current branch. No worktree. No new branch.
- Do not commit unless the operator asks.
- Do not push.

## Steps

### Step 1: Debounced visit hook

Create `resources/js/hooks/use-debounced-visit.ts`.

Behavior:

- Input: a function `visit(query: Record<string, string>)` that calls `router.get` with `{ preserveState: true, preserveScroll: true, replace: true }` and the same named route the page already uses (Wayfinder URL).
- `schedule(query)` — debounce 300ms, then visit. Empty strings should be omitted from the query (so Clear and blank search hit the unfiltered index).
- `flush(query)` — cancel the timer and visit immediately (use this on `<select>` change).
- `cancel()` on unmount.

Do not use a new dependency. A `window.setTimeout` is enough.

**Verify**: `npm run types:check` → exit 0 after the hook exists and is exported.

### Step 2: Shared submissions table

Create `resources/js/components/submissions/submissions-table.tsx` that renders the table currently duplicated in `submissions/index.tsx` (lines 119–191) and `dashboard.tsx` (lines 221–298).

- Props: `{ submissions: SubmissionSummary[]; slug: string }`.
- Waiver cell: **use the index version** (amber "Awaiting signature" + `FileSignature` when unsigned; secondary "Signed" when signed). Dashboard currently looks weaker — that is the bug.
- Keep `ClickableTableRow`, `#id` link, `StatusBadge`, `TableOpenCell`, `formatDate`.

Replace both call sites with `<SubmissionsTable submissions={...} slug={slug} />`. On the index page, pass `submissions.data`.

**Verify**: `npm run types:check` → exit 0.

### Step 3: Instant filters on the three list pages

On submissions, customers, and waivers index pages:

1. Keep the existing GET query keys (`search`, `status`, `package_code`). Tests assert those.
2. Remove the Filter / Search submit button.
3. Wire the search `<Input>` as a **controlled** value initialized from `filters.*`. On change, `schedule` a visit.
4. Wire `<NativeSelect>` to `flush` immediately on change.
5. Show a ghost **Clear** `Link` to the unfiltered index whenever any filter is set (waivers is missing this today).
6. Keep `EmptyState` copy that depends on `filtering`.

Do not wrap these in the Inertia `<Form>` once visits are programmatic — a form without a submit button is a trap. If you keep `<Form>` for progressive enhancement, the inputs must still not require a click.

Prefetch is already on sidebar links; do not add extra prefetch on every keystroke.

**Verify**: `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CustomerTest.php tests/Feature/WaiverTest.php` → all pass (query contracts unchanged).

### Step 4: Shop chrome + feedback

1. `nav-main.tsx`: change `Platform` to `Shop`.
2. `CopyPortalLinkButton` in `submissions/show.tsx`: after a successful `clipboard.writeText`, call `toast.success('Portal link copied')` (keep the brief "Copied" label too). On failure, `toast.error('Could not copy link')`.
3. `submission-cards.tsx` empty state: pass `action` that opens the same Add-card `FormDialog` trigger (or a `Button` that is that trigger). Do not invent a second add path.
4. Optional, only if tiny: `submission-details.tsx` `recentlySuccessful` → `toast.success('Submission updated.')` instead of (or in addition to) the inline "Saved."

**Verify**: `npm run types:check` && `npm run check` → exit 0.

## Test plan

- No new Pest tests. Query strings and Inertia components do not change. This project has no browser Pest plugin (see testing-best-practices: do not add one).
- Existing search/filter tests in `CustomerTest.php` (`customers can be searched by name, email, or handle`) and waiver/submission index tests remain the contract.
- Verification: the four PHP test files in the commands table, plus `npm run types:check`.

## Done criteria

- [ ] Submissions, customers, and waivers lists filter without a submit button
- [ ] Selects apply immediately; text search is debounced (~300ms)
- [ ] Waivers list has a Clear control when filtering
- [ ] Dashboard and submissions index share one table component and the same waiver badge
- [ ] Sidebar group label is `Shop`
- [ ] Copy portal link fires a Sonner toast
- [ ] Cards empty state has an Add card action
- [ ] `npm run types:check` exits 0
- [ ] `npm run check` exits 0
- [ ] `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CustomerTest.php tests/Feature/WaiverTest.php tests/Feature/DashboardTest.php` exits 0
- [ ] No PHP files modified
- [ ] `plans/README.md` status row for 002 updated

## STOP conditions

Stop and report back (do not improvise) if:

- Wayfinder `index.form.get` / `index.url` shapes do not support the query object you need — do not invent a raw string URL if a Wayfinder helper exists; report the API you found.
- Instant visits drop `withQueryString()` pagination (page 2 + search). Preserve existing query keys when visiting.
- You believe you must change a controller to make debounce work. You must not. Report instead.
- A step's verification fails twice after a reasonable fix attempt.

## Maintenance notes

- Payments index has its own filter UX; if you later instant-ify it, reuse `use-debounced-visit`, do not copy timeouts.
- Reviewer: watch for request storms (debounce too low) and for losing focus on the search input (Inertia must `preserveState`).
- Plan 004 will move `CopyPortalLinkButton`; keep the toast when that happens.
