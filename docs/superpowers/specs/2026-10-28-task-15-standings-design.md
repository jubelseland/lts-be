# Task 15 — Standings, Points & Head-to-Head Design

## Intent

Build LTS category/group standings as a rebuildable projection of official LTS match results. Operators can inspect standings and explicitly rebuild them under existing LTS permissions. No public standings, statistics, qualification, bracket seeding, or Tenant tournament integration is included.

## Goals and boundaries

- Consume only `CompetitionMatch` records in `COMPLETED` state with a related `MatchResult` in `CONFIRMED` state.
- Use confirmed base scores for W/D/L, goals, points, and head-to-head. Penalty tallies continue to affect advancement only.
- Keep separate tables per `CompetitionGroup` whenever a category has groups; otherwise build one category-level table from approved entries and context-free matches.
- Persist only rebuildable standings output. Official results and category/group/entry records remain the source of truth.
- Keep all screens and actions inside `/lts`; do not modify Platform, Tenant, or legacy academy tournament behavior.
- Do not add public APIs, qualification logic, match-event statistics, or new dependencies.

## Approaches

1. **Projection table and rebuild service — selected.** A `CompetitionStanding` table stores computed totals and rank; a service rebuilds a whole category/group scope atomically and repairs stale rows. Task 14 confirmation and reopening invoke that service in their existing transactions. This meets the required rebuild/repair and immediate consistency contract.
2. **Compute standings on page reads.** This avoids persisted rows but cannot provide the specified rebuild action or a repairable projection and makes every page read recalculate match history. Rejected because it does not satisfy the Task 15 contract.

## Scoring and ranking

Categories gain nonnegative integer win/draw/loss points with defaults 3/1/0 and an ordered list of supported tie-break criteria. Defaults are goal difference, goals for, then head-to-head points, head-to-head goal difference, and head-to-head goals for. Criteria partition tied entries in order; only equal subgroups continue to the next criterion. Head-to-head calculations use only completed, confirmed base scores among entries tied at that stage. Any unresolved sporting tie is marked `is_tied`; a stable entry-based ordering is used only for deterministic display and is not described as a sporting tie-break.

Scoring rules are editable only while the parent competition is Draft or Registration. Service/model validation must enforce this even if the UI is bypassed. Active and later competitions with missing legacy settings use the stated defaults.

## Data and rebuild behavior

Each standing row belongs to a category, optionally a group, and one `CompetitionEntry`; it stores sequential display rank, played, wins, draws, losses, goals for/against/difference, points, tied state, and rebuild timestamp. Database uniqueness must cover both nullable category-wide scope and non-null group scope on PostgreSQL and SQLite. Rebuilds lock the category and relevant group, derive participants from approved category entries or group assignments, aggregate all eligible matches without N+1 queries, upsert current rows, and remove stale projection rows. Confirm/reopen plus affected-scope rebuild share the Task 14 transaction; round matches do not affect standings.

## UI and authorization

Add a read-only Filament standings page in the LTS panel under `Kompetisi`, selected through Competition → Category → optional Group. It displays rank, entry/team, club, P/W/D/L, GF/GA/GD, points, and a tied marker. Viewing requires `statistics.view`; explicit rebuild requires `statistics.rebuild`; category rule editing uses `competitions.manage`. No standing CRUD is exposed. Category scoring controls use native Filament fields and are disabled/hidden after the competition leaves Draft/Registration.

## Verification

Feature tests cover score aggregation, configured scoring, group isolation, standalone categories, round/nonofficial/cancelled exclusion, penalty base-score behavior, two- and multi-entry head-to-head partitioning, stable unresolved ties, confirm/reopen integration, rule locks, stale-row repair, and permission boundaries. PostgreSQL verification uses a newly created disposable Task 15 database, never populated `ssb` or retained Task databases. Existing unrelated regression failures and Composer advisories are reported without widening scope.

## Implementation report

On completion, create `docs/implementation/TASK-15-LTS-STANDINGS-HEAD-TO-HEAD.md` with the sections required by the Task 15 prompt. Stop after Task 15; Task 16 is not started. No commit or push.
