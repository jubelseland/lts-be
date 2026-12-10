# Task 09 — Competition Entry & Registration Workflow Plan

## Scope

Implement the LTS-owned `CompetitionEntry` as the single competition participation record. Keep existing academy `TournamentTeam` and `TournamentRoster` behavior separate. No Task 10 roster, payment, eligibility, group, match, public API, or self-service work.

## Evidence and decisions

- `CompetitionCategory` belongs to `Competition`; `CompetitionEntry` stores `competition_category_id` and derives Competition through that relation.
- `LtsPermissionCatalog` already defines `entries.view` and `entries.manage`; use those permissions without changing roles or other auth realms.
- `LtsPanelProvider` is the only panel to register the new resource in.
- `CompetitionLifecycleService` already serializes Competition transitions; extend its Registration-to-Active path with a pending-entry check.
- Use a normalized display-name key and a partial unique index on `(club_id, competition_category_id, normalized_display_name)` excluding Rejected and Withdrawn rows. Restrict supported databases to PostgreSQL and SQLite, as Task 08 already does for a partial-index invariant.
- Docker Engine is unavailable. Do not use the populated local `ssb` database. Task 08 PostgreSQL preflight is therefore NOT PERFORMED.

## Implementation sequence

1. Add focused feature tests for lifecycle, multiple named entries, normalized duplicate prevention and terminal resubmission, active master-data checks, competition activation guard, permissions, and `/lts`-only routes. Run tests to confirm RED.
2. Add an additive migration for `competition_entries`, restrictive Club/Category FKs, nullable reviewer/withdrawal actor references, lookup indexes, and PostgreSQL/SQLite partial uniqueness excluding terminal statuses.
3. Add the six-case Indonesian-labeled status enum, UUID model/factory, derived Competition relationship, `approved()` query scope, safe name normalization, and no-delete behavior.
4. Add a transaction-based lifecycle service. Lock entries before transitions, lock Competition for activation, recheck phase and active Club/Category inside transactions, write actor/reason/timestamps, and reject invalid transitions.
5. Extend the Competition lifecycle service so Registration cannot advance to Active while Submitted or Under Review entries exist.
6. Add one LTS Filament resource under Kompetisi with searchable dependent Competition/Category/Club selectors, status/competition/category/club filters, no delete action, draft-only identity editing, and permission-gated review/approve/reject/withdraw actions delegated to the service.
7. Register the resource in `LtsPanelProvider` only. Do not change Platform, Tenant, or legacy tournament flows.
8. Run Pint, focused Task 09 suites, applicable Task 04/05/06/07/08 regressions, route checks, Composer audit (no dependency updates), and inspect final diff/status. Record PostgreSQL and browser limitations accurately.
9. Create `docs/implementation/TASK-09-LTS-COMPETITION-ENTRY.md` with the required implementation and verification report.

## Acceptance checks

- Only the six specified statuses are persisted; new entries start Draft server-side.
- Different named entries for one Club/Category are allowed; normalized active duplicates are rejected; Rejected/Withdrawn history does not block a retry.
- Competition is derived from Category and never duplicated on the entry.
- Invalid phase, inactive master data, category mismatch, invalid transition, missing reason, or duplicate is rejected server-side.
- Approval is the single transition into the canonical approved participant query.
- Registration-to-Active is blocked only by Submitted/Under Review entries.
- Only LTS `entries.view/manage` permissions gate this resource; no delete and no `/platform` or `/app` routes.
- No legacy tournament dual-write, production business seeds, dependency changes, commits, or pushes.
