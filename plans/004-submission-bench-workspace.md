# Plan 004: Turn submission show into a bench workspace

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
> **Drift check (run first)**: `git diff --stat ba66bb3..HEAD -- resources/js/pages/submissions/show.tsx resources/js/components/submissions/submission-cards.tsx resources/js/components/submissions/submission-billing.tsx resources/js/components/submissions/submission-shipping.tsx resources/js/components/submissions/submission-details.tsx resources/js/components/submissions/workspace-tabs.tsx resources/js/components/ui/collapsible.tsx tests/Feature/SubmissionTest.php`
> If any in-scope file changed since this plan was written, compare the
> "Current state" excerpts against the live code before proceeding; on a
> mismatch, treat it as a STOP condition.

## Status

- **Priority**: P1
- **Effort**: L
- **Risk**: MED
- **Depends on**: plans/003-cut-inertia-payload-waste.md
- **Category**: direction
- **Planned at**: commit `ba66bb3`, 2026-10-16

## Why this matters

The submission page is the shop floor. Today the real work (cards, photos) shares a four-tab control with Details, Billing, and Shipping. Balance due sits in a summary strip that cannot take a payment. Recording money or a shipment means leaving the card table. This plan keeps every existing component and rearranges show into a single-scroll bench: cards are the stage, money and shipping sit in a rail, details tuck into a collapsible. No new design system. No new routes.

## Current state

- `resources/js/pages/submissions/show.tsx` — header, waiver `Alert`, summary strip (card count / balance / waiver), then `WorkspaceTabs` with `cards` | `details` | `billing` | `shipping`. Tab is remembered via `useRemember(..., \`submission:${id}:tab\`)` (lines 28–31, 119–161).
- `resources/js/components/submissions/submission-cards.tsx` — card table + add/edit dialogs + `CardPhotoManager`. Empty state may already have an Add action if 002 landed.
- `resources/js/components/submissions/submission-billing.tsx` — `lg:grid-cols-[minmax(0,1fr)_20rem]`: payments table + totals card. Record payment is a `FormDialog`.
- `resources/js/components/submissions/submission-shipping.tsx` — inbound/outbound list (same dialog pattern as billing).
- `resources/js/components/submissions/submission-details.tsx` — status / customer / notes form. `customers` may be deferred after 003; the disabled-current-customer fallback must keep working.
- `resources/js/components/ui/collapsible.tsx` — already in the repo. Use it. Do not add a package.
- `resources/js/components/submissions/workspace-tabs.tsx` — still used by photo manager (plan 005). **Do not delete it.**
- Tests hit `submissions/show` as an Inertia component and assert props (`tests/Feature/SubmissionTest.php` "the submission page includes cards..."). They do not assert tab labels.

**Convention:** match existing page chrome (`flex flex-col gap-6 p-4 md:p-6`, `Heading`, `Button`, `Alert`, `rounded-xl border`). Read `.cursor/skills/inertia-react-development/SKILL.md` and `.cursor/skills/tailwindcss-development/SKILL.md` before layout work. Use Wayfinder links already imported on the page.

## Commands you will need

| Purpose        | Command                                                                                                                                               | Expected on success |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| Types          | `npm run types:check`                                                                                                                                 | exit 0              |
| Frontend check | `npm run check`                                                                                                                                       | exit 0              |
| Feature tests  | `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CardTest.php tests/Feature/PaymentTest.php tests/Feature/ShipmentTest.php` | all pass            |

## Suggested executor toolkit

- `.cursor/skills/inertia-react-development/SKILL.md`
- `.cursor/skills/tailwindcss-development/SKILL.md`
- Do not introduce new UI primitives. Reuse `Card`, `Button`, `Alert`, `Collapsible`.

## Scope

**In scope**:

- `resources/js/pages/submissions/show.tsx`
- `resources/js/components/submissions/submission-billing.tsx` (layout only — extract a compact rail-friendly totals block if needed)
- `resources/js/components/submissions/submission-shipping.tsx` (heading density only if required to sit in the rail)
- `resources/js/components/submissions/submission-details.tsx` (wrap nothing unless the collapsible lives here; prefer wrapping from show.tsx)
- `resources/js/components/submissions/submission-cards.tsx` (description copy only, if it still says "Open Photos" in a tab world)

**Out of scope**:

- New routes, controllers, or payload keys.
- Photo manager / annotator (plan 005).
- Invoice storage.
- Rewriting `FormDialog`, payment/shipment forms, or card forms.
- Deleting `workspace-tabs.tsx`.
- Visual redesign of the rest of the app.
- Changing waiver / status rules (plan 001).

## Git workflow

- Stay on the current branch. No worktree. No new branch.
- Do not commit unless the operator asks.
- Do not push.

## Steps

### Step 1: Remove the four-tab shell

In `show.tsx`, delete `WorkspaceTabs` and `useRemember` for the tab. Import the four section components directly.

Replace the body (everything after the waiver `Alert`) with this **exact structure** (class names can be tweaked for spacing, not for a new aesthetic):

```tsx
<div className="bg-muted/30 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border px-4 py-3 text-sm">
  {/* keep existing cards / balance / waiver chips */}
  {/* NEW: Record payment FormDialog trigger in this strip, next to balance */}
</div>

<div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
  <SubmissionCards {...props} />

  <aside className="flex flex-col gap-6">
    <SubmissionBilling {...props} />
    <SubmissionShipping {...props} />
  </aside>
</div>

<Collapsible>
  <CollapsibleTrigger asChild>
    <Button variant="ghost" className="px-0">Details and danger zone</Button>
  </CollapsibleTrigger>
  <CollapsibleContent className="mt-4 space-y-6">
    <SubmissionDetails {...props} />
    {/* existing ConfirmDeleteDialog + Delete button */}
  </CollapsibleContent>
</Collapsible>
```

Read `collapsible.tsx` and copy the import style from any existing consumer if one exists; otherwise import from `@/components/ui/collapsible` the way other `ui/*` components are imported.

Default the collapsible **closed**. Details are low-frequency (status, reassign, notes, delete).

On viewports below `xl`, the grid stacks: cards, then billing, then shipping, then details. That is the mobile bench. Do not reintroduce tabs for mobile.

**Verify**: `npm run types:check` → exit 0.

### Step 2: Make billing fit the rail

`SubmissionBilling` is currently a 2-column grid (table + totals). In the rail it will be ~22rem wide and look broken.

Change `SubmissionBilling` to a **single column**: totals card first, then the payments heading + Record payment + table/empty state. Remove `lg:grid-cols-[minmax(0,1fr)_20rem]`.

Keep every form, route, and label. Suggested amount is still `totals.balance` when positive.

Put a **second** Record payment control in the summary strip on `show.tsx` (same `FormDialog` + `storePayment.form(ids)` + `PaymentFormFields` already used in billing). Duplicate the dialog markup; do not invent a global modal store. Import `FormDialog` / `PaymentFormFields` / `store` from `@/routes/submissions/payments` the same way billing does.

**Verify**: `php artisan test --compact tests/Feature/PaymentTest.php` → all pass (POST contracts unchanged).

### Step 3: Tighten shipping for the rail

Do not rewrite shipping. If its heading block is huge, drop it to `Heading variant="small"` if it is not already. Keep add/edit/delete dialogs.

**Verify**: `php artisan test --compact tests/Feature/ShipmentTest.php` → all pass.

### Step 4: Copy and types

- Page description / card section copy should not say "tabs" or "Open the Billing tab".
- Keep `CopyPortalLinkButton` behavior from plan 002 if it is already toasted; if 002 has not run, leave the button as you found it (do not "improve" it here).
- Breadcrumbs stay `Submissions / #id`.

**Verify**: `npm run types:check` && `npm run check` → exit 0. `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CardTest.php tests/Feature/PaymentTest.php tests/Feature/ShipmentTest.php` → all pass.

## Test plan

- No new Pest tests unless you change a form action or prop name (you must not).
- Existing show/update/card/payment/shipment tests are the contract.
- This project has no browser runner. Do not add one.

## Done criteria

- [ ] `submissions/show.tsx` has no `WorkspaceTabs` and no tab remember key
- [ ] Cards, billing, and shipping render on one scroll; details are in a closed-by-default `Collapsible`
- [ ] Balance strip can record a payment without scrolling to billing
- [ ] `SubmissionBilling` is single-column (rail-safe)
- [ ] `workspace-tabs.tsx` still exists (photos still use it until 005)
- [ ] `npm run types:check` exits 0
- [ ] `npm run check` exits 0
- [ ] `php artisan test --compact tests/Feature/SubmissionTest.php tests/Feature/CardTest.php tests/Feature/PaymentTest.php tests/Feature/ShipmentTest.php` exits 0
- [ ] No PHP files modified
- [ ] `plans/README.md` status row for 004 updated

## STOP conditions

Stop and report back (do not improvise) if:

- Plan 003 is not done and `customers` is still a required always-present array — continue anyway (details still works). If 003 **is** done and `customers` is missing, do not revert 003; keep the fallback.
- `Collapsible` in this repo has a different export than Trigger/Content. Use what the file exports. Do not wrap a new primitive.
- Fitting billing in the rail seems to require deleting payment edit/delete. It does not. Keep them.
- You want to add a new page or route. Stop.
- A step's verification fails twice after a reasonable fix attempt.

## Maintenance notes

- Plan 005 will turn the Photos button into a link. Leave `CardPhotoManager` mounted in the cards table until then.
- Reviewer: check a submission with 0 payments and 0 shipments (empty states in a narrow rail) and one with many cards (page length).
- `useRemember` tab keys (`submission:{id}:tab`) become dead localStorage entries. Do not write a migration for that.
