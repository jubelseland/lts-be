# Task 11 — Groups and Competition Structure

## Goal

Implement LTS competition groups, approved-entry assignment, knockout/placement round definitions, lifecycle guards, and the LTS Filament administration described in Task 11. Preserve the existing Tenant tournament system and stop before Task 12.

## Execution plan

1. Add focused Pest coverage first for ownership, approval/category/capacity/seed constraints, activation and withdrawal behavior, round lifecycle, panel access, and legacy separation. Run it to confirm the expected failures.
2. Add additive schema, models, enums, factories, and application services with database constraints and transaction/locking rules.
3. Integrate approved-entry withdrawal and competition activation guards without changing existing status or roster behavior.
4. Add LTS-only Filament group/round resources and service-backed group assignment management using the existing shell, permissions, and navigation conventions.
5. Run focused and adjacent regression tests, migration checks, Composer audit, PostgreSQL verification only against the existing isolated test database, and targeted formatting. Write the requested implementation report and stop.

## Constraints

- Do not modify Platform/Tenant authorization, legacy Tournament models, dependencies, or unrelated dirty Task 01–10 work.
- Do not create matches, fixtures, standings, public routes/APIs, or fake business geography.
- No commit or push.

## Workspace note

The current checkout is a standard working tree with pre-existing uncommitted Task 01–10 changes. Work in place to preserve those changes; no isolation worktree is created. The existing `ssb-pgsql` PostgreSQL 16 container is stopped and has a project-named volume. Inspect its configured database and use only the isolated `liga_top_skor_test` database if it exists; never use `ssb` or another populated database for Task 11 migrations.
