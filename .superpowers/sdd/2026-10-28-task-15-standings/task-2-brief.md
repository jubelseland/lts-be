### Task 2: Projection schema and basic standings aggregation

**Files:** standings migration/model/service and `tests/Feature/LtsStandingsTest.php`.

- [ ] Add failing tests for standalone category totals, custom 2/1/0 points, zero-game approved entries, and exclusion of Draft/non-confirmed/cancelled/round fixtures.
- [ ] Run focused tests and confirm expected missing model/service behavior.
- [ ] Add `CompetitionStanding` schema with unique `(category, entry)` for null group and `(category, group, entry)` for grouped rows, restrictive FKs, nonnegative checks, rank/count/score fields, and `rebuilt_at`.
- [ ] Implement the scope rebuild in `StandingsService`: lock category and optional group; load approved participants and eligible confirmed-result matches in bounded eager queries; calculate W/D/L/GF/GA/GD/points; atomically upsert and remove stale scope rows.
- [ ] Rerun aggregation, scope, and projection uniqueness tests on SQLite.

