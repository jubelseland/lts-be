### Task 1: Category scoring configuration

**Files:** enum, category migration, `CompetitionCategory.php`, category relation manager, `tests/Feature/LtsStandingsTest.php`.

- [ ] Add failing test for default scoring (3/1/0), JSON default tie order, custom nonnegative scoring, invalid/duplicate criteria, and rules locked outside Draft/Registration.
- [ ] Run focused test and verify failure is due to missing rule fields/validation.
- [ ] Add `StandingsTieBreaker` enum and additive category columns with PostgreSQL nonnegative checks; expose 3/1/0 plus ordered defaults in model and enforce lifecycle lock server-side.
- [ ] Add native Filament fields under “Aturan Klasemen” using competition status to disable edits; preserve save-time model protection.
- [ ] Rerun category scoring tests and adjacent category/competition feature tests.

