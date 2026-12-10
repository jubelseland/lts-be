# SDD ledger — plan: docs/superpowers/plans/2026-11-08-cup-bracket-generation.md

Spec: The user-approved design is in the conversation; no standalone spec file exists.

Ruling: Work in the current checkout instead of creating a worktree — many competition module source files are currently untracked in this checkout and a new worktree based on HEAD would omit them — cost if wrong: unrelated local work may complicate review, so only scoped files will be touched.

Ruling: Do not add or run tests — the active session instruction explicitly prohibits it unless the user asks — cost if wrong: behavior is less verified; PHP syntax, Pint, and build checks will be used where applicable.

Pre-flight: Task 1 produces template/bracket/category schema; Tasks 2–5 consume the category and bracket interfaces. Existing CompetitionMatch and MatchResult lifecycles must be preserved; extend rather than bypass their services.

Ruling: The registration capacity belongs to the selected category, while the generated opening bracket uses the next power of two for the actual approved participant count. This avoids filling a 64-team bracket with needless byes when only a few teams enter; the configured cap still blocks later registrations.

Ruling: All pending review and payment approval must finish before bracket generation. Creating a bracket closes that category to new registrations and approvals; moving a CUP competition from registration to active requires each active category with at least two approved teams to have a locked bracket. Categories with fewer than two approved teams cannot produce a match and do not block the other categories from starting.

Task 1: complete — CUP presets, category settings, bracket/tie schema, factories, and idempotent seeding are in place.
Task 2: complete — Filament setup, registration cap, and read-only template catalog are connected.
Task 3: complete — random generation, byes, persistent ties/matches, reorder service, and drag-and-drop page are connected.
Task 4: complete — lock/history/reopen guards are connected.
Task 5: complete — match result flow resolves single and two-leg ties, records extra time/penalties/evidence, and renders aggregate history; existing match events keep goal attribution constrained to the participating teams' verified roster.

Verification: scoped Pint formatting, PHP syntax checks, Blade view cache, LTS route registration, and `npm run build` passed. Tests were not run per session instruction. Migrations and seeders were updated but not executed against the database.
