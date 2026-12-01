# Task 19 — Competition Finance & LTS Notifications

## Objective

Add competition fee invoicing, payment recording, expense tracking, a finance summary, and narrowly scoped LTS workflow notifications. This implementation is an operational finance record, not a general ledger or payment gateway.

## Skills Used

Laravel specialist, Filament, security and hardening, test-driven development, PostgreSQL, UI/UX, documentation, and verification guidance were applied. The codebase-memory index was stale for the active Task 19 files, so source inspection was used to verify behavior.

## Finance Boundary

Finance models and UI are LTS-owned. All finance mutations require `competition-finance.manage`; the summary and resources use `competition-finance.view`/`competition-finance.manage`. No Platform or Tenant user, role, permission, or billing model was changed.

## Registration Fee

`competition_categories.registration_fee` is nullable `BIGINT`, interpreted as whole Rupiah. PostgreSQL enforces nonnegative values. The category resource allows editing only while the competition is Draft or Registration; the value is frozen after registration closes. An invoice can only be issued for an approved entry in a category with a positive fee. The default amount snapshots the category fee; an authorized operator may enter a different positive whole-Rupiah amount where a fee exists. Null or zero fee cannot be bypassed by submitting a custom amount.

## CompetitionInvoice

One invoice is allowed per competition entry, enforced by a unique foreign key. Invoice numbers are unique `LTS-YYYY-XXXXXXXX` identifiers. Invoices retain their original entry, number, and amount. They are not hard-deleted; cancellation is an audited state change requiring a reason, and is allowed only when no active payment remains.

## Invoice Status Derivation

Status is derived from cancellation, active payment totals, and due date; no duplicate status column is stored. Precedence is Cancelled, Paid, Overdue, Partially Paid, then Unpaid. Overdue means a due date strictly earlier than today. Voided payments are excluded from paid totals.

## CompetitionPayment

Payments are positive whole-Rupiah amounts with method `cash`, `bank_transfer`, or `other`, a paid timestamp, and optional reference/notes. Payment rows are immutable after recording and are corrected by voiding with a required reason. Active payments cannot exceed the outstanding invoice amount. A row lock around invoice payment recording protects concurrent balance checks.

## Partial Payments

Any number of partial payments may be recorded, provided their active total does not exceed the invoice amount. A fully settled invoice becomes Paid by derived status. Voiding a payment restores its amount to the outstanding balance.

## Payment Void

Payments are never hard-deleted through the finance UI or service. Void time, actor, and reason are retained. A voided payment cannot be voided again.

## CompetitionExpense

Expenses belong to a competition and record description, positive whole-Rupiah amount, date, optional payee/reference/notes, and recording actor. Expenses are corrected through a reasoned void; no edit or delete workflow is exposed.

## Finance Summary

The LTS finance page selects a competition and reports total active invoices, received payments, outstanding balance, active expenses, and net cash (`received - expenses`). Cancelled invoices, voided payments, and voided expenses are excluded. This is a cash-oriented operational summary, not accounting recognition or reconciliation.

## Money Representation

Amounts are integer Rupiah stored as signed `BIGINT` with PostgreSQL check constraints requiring positive invoice/payment/expense amounts and nonnegative category fees. Application validation also rejects decimal, zero, and negative transaction values on SQLite. `RupiahFormatter` centralizes display formatting.

## Authorization

The implementation reuses existing `competition-finance.view` and `competition-finance.manage` permissions. Service methods independently check the manage permission for all writes. No role-name authorization was added. Finance routes/resources are registered only in the `/lts` panel.

## Filament Finance UI

- `/lts/competition-finance`: competition selector and five summary metrics.
- `/lts/finance/invoices/competition-invoices`: searchable invoice list, competition/status filters, and approved-entry invoice creation.
- `/lts/finance/invoices/competition-invoices/{record}`: invoice details, payment recording, and reasoned cancellation.
- Invoice payment history supports reasoned voiding, without edit/delete.
- `/lts/finance/expenses/competition-expenses`: searchable expense list, competition filter, create form, and reasoned void.
- Competition category registration fee is exposed in the existing category editor and frozen after registration.

Actions are permission-gated and use the existing LTS Filament theme. Amounts are shown in Rupiah; no new frontend package or assets were introduced.

## Notification Architecture

`LtsWorkflowNotificationService` sends Filament database notifications for three events: a submitted entry awaiting review (`entries.manage`), a match awaiting official result (`results.manage`), and a fully settled entry invoice (`entries.manage`). Notifications link to the related LTS resource. The settling notification is emitted only on the transition to fully paid.

## Notification Infrastructure Reuse

`LtsUser` now uses Laravel's `Notifiable` trait and its notifications relation targets `LtsDatabaseNotification`. The LTS panel enables the Filament notification center in the topbar with 30-second polling. The existing `notifications` table is tied to SSB users and requires `tenant_id`/`user_id` with its own translation structure, so LTS uses a separate standard-shaped `lts_database_notifications` table with JSONB payloads. SSB notification storage remains untouched.

## Recipient Resolution

`LtsNotificationRecipientResolver` considers only active `LtsUser` records and calls the existing effective-permission check after eager-loading roles and permissions. The initiating actor is excluded when supplied. Recipients are loaded in chunks; no role names are hard-coded.

## Entry Submitted Notification

Entry submission queues a notification for active users with `entries.manage`, excluding the submitting actor. It contains competition/category, entry, and club labels and links to the LTS entry editor.

## Awaiting Result Notification

Transitioning a live match to awaiting official result queues a notification for active users with `results.manage`, excluding the acting user. It contains competition/category and match/team context and links to the LTS match operations page.

## Invoice Settled Notification

The payment that changes an invoice from not fully paid to fully paid queues a notification for active users with `entries.manage`, excluding the recorder. Partial payments and subsequent payment changes do not emit another settlement notice.

## After-Commit Safety

Workflow notifications use `DB::afterCommit()`. A transaction rollback therefore cannot leave a notification for a state change that did not commit. Notifications are reloaded by identifier after commit, so they are skipped if the source record is unavailable.

## Notification Privacy

The notification body includes only operational labels, invoice number, and settlement/match/entry context. It does not copy internal notes, payment references, cancellation reasons, or expense details.

## Database Schema / Constraints

Application tables added:

- `competition_invoices`: one restricted entry FK, unique invoice number, positive amount, issue/due/cancellation metadata, actor references, and notes.
- `competition_payments`: restricted invoice FK, positive amount, method constraint, payment and void audit metadata.
- `competition_expenses`: restricted competition FK, positive amount, expense and void audit metadata.
- `lts_database_notifications`: Laravel-compatible polymorphic recipient columns, JSONB data, read timestamp, and recipient/read index.
- `competition_categories.registration_fee`: nullable nonnegative integer Rupiah amount.

Actor FKs use `nullOnDelete`; operational ownership FKs use restrict behavior. PostgreSQL check constraints are installed only on PostgreSQL; application validation provides the SQLite test behavior. No finance data is seeded.

## PostgreSQL Verification

PostgreSQL runtime verification was performed on the isolated `liga_top_skor_task19_test` database, not `lts_db` or the SSB PostgreSQL database. All migrations applied there, including PostgreSQL-specific checks. The focused finance feature suite passed after the final code/style pass: **14 tests, 49 assertions**. The test database is disposable and contains only test data.

## Tests

Focused finance tests cover fee freezing, approved-only issuance, positive whole-Rupiah validation, invoice uniqueness, partial/full payment, overpayment, void/cancel behavior, expense summaries, permission enforcement, notification recipients/privacy, and rollback behavior. Finance tests also ran with existing entry, match, result, panel separation, and authorization regression tests: **91 tests, 347 assertions passed** on the default SQLite test connection.

`vendor/bin/pint --dirty --format agent` passed. `git diff --check` passed. Routes were inspected and the finance page/resources appear under `/lts`; no finance route was introduced under `/platform`, `/app`, or the public website. Browser-based visual verification was not performed; route and Filament Livewire tests were used. No frontend build was needed because no JS/CSS changed.

## Browser Verification

Not performed. No browser automation tool was available in the task environment. Automated Filament/Livewire feature and route tests cover the implemented flows.

## Dependencies

No dependency was added or updated for Task 19. No payment gateway or finance package was introduced.

## Composer Security Status

`composer audit --format=json` reports **9 advisories across 5 packages** in the currently installed dependency set: Filament, League CommonMark, Livewire, PhpSpreadsheet, and Symfony HttpFoundation. No dependency change was made as part of Task 19, and the workspace's Composer files were already modified before this task. These findings need a separate reviewed dependency-security task; they were not silently changed as part of finance work.

## Platform / Tenant Separation

LTS finance authorization uses `LtsUser` and the existing LTS permission catalog. No Platform or Tenant roles, permissions, finance tables, users, notification relations, or billing workflows were changed. The existing SSB `notifications` table remains unchanged.

## Public Regression

No public finance pages or APIs were added. No public-facing route/view was changed by Task 19. The regression set covered public/panel separation through existing panel and workflow tests; no Task 19 public consumer was identified.

## Known Risks

- This is not a ledger: it does not provide tax handling, refunds, reconciliation, accounting periods, or external payment verification.
- Administrators must use void/cancellation reasons for corrections; reports remain operational summaries and are not audit-certified statements.
- Composer audit currently returns nonzero due to the nine dependency advisories listed above.
- Browser rendering at mobile/tablet widths was not manually inspected.

## Input for Task 20

The finance foundation can be referenced by future workflows through the LTS finance service and existing competition entry/invoice relationships. Task 20 should define any transfer or other new financial semantics explicitly rather than treating transfers as competition registration invoices. No Task 20 implementation was started.
