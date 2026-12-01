# Task 12 Match Core Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** Implement the LTS match scheduling and bracket-source foundation under `/lts`, with direct Entry participants, strict lifecycle and graph validation, and no scores or events.

**Architecture:** `CompetitionMatch` belongs to a `CompetitionCategory` and optionally one Group or Round. An application service owns creation, structural editing, scheduling, status changes, safe deletion, and bracket dependency checks. Match resources use existing LTS RBAC and never alter legacy Tenant TournamentMatch.

**Tech Stack:** Laravel 13, PHP 8.4, PostgreSQL 16, Filament 5, Pest 3, existing LTS enums/models/services.

**Spec:** Task 12 attachment, Match Core, Scheduling & Bracket Match Graph.

## Global Constraints

- No new dependency, public API/page, result/event/lineup/standings behavior, or Task 13 implementation.
- Keep participants as `CompetitionEntry`; keep competition derived through category.
- A match has zero or one of `CompetitionGroup` and `CompetitionRound`.
- Preserve all existing dirty work and Tenant/Platform boundaries; no commit or push.
- Only claim PostgreSQL behavior actually exercised on a new disposable Task 12 database.

## Review Focus

- Cross-category or non-approved direct Entry and wrong Group assignment are rejected.
- Source matches are round-only, earlier, same-category and acyclic; duplicate outcome slots are rejected.
- Lifecycle transitions, status mass assignment, schedule requirements, reason requirements, and venue activity are enforced server-side.
- Referenced entries cannot withdraw and depended-on matches cannot be deleted/cancelled in ways that strand active fixtures.
- Existing role permissions and panel registration remain scoped to `/lts`.

### Task 1: Match Model, Enums, Migration and Factory

**Files:** `app/Models/CompetitionMatch.php`, match lifecycle/source enums, additive `matches` migration, `database/factories/CompetitionMatchFactory.php`, relationships on Category/Group/Round/Entry/Venue.

- [x] Add schema, indexes, FKs, and practical database checks for context exclusivity and positive numbers.
- [x] Add model guards that initialize DRAFT, prevent direct status changes, enforce safe deletion, and omit score/result fields.
- [x] Add factory states for direct, group, and round structure without seeded business records.
- [x] Verify migration on SQLite and a dedicated disposable PostgreSQL database.

### Task 2: Match Service and Entry Withdrawal Guard

**Files:** `app/Services/CompetitionMatchService.php`, update `CompetitionEntryLifecycleService.php`, focused feature tests.

- [x] Test and implement context/direct/source-slot validation, bracket order/cycle checks, lifecycle transitions, safe delete, and source dependency guards.
- [x] Block Approved Entry withdrawal before Task 11 group-assignment removal if an active match directly references the Entry.
- [x] Keep service mutations transactional and independently permission-gated through `matches.manage`.

### Task 3: LTS Filament Resource

**Files:** `app/Filament/Lts/Resources/Matches/**`, `LtsPanelProvider.php`.

- [x] Add lazy dependent selectors and context-specific source selectors capped at 50.
- [x] Add match table, server-side filters, readable source labels, and only lifecycle-appropriate service-backed actions.
- [x] Register only in `/lts`; use `matches.view` / `matches.manage`.

### Task 4: Verification and Documentation

**Files:** focused tests, `docs/implementation/TASK-12-LTS-MATCH-CORE.md`, plan progress ledger.

- [x] Run focused SQLite tests and adjacent Task 08–11/LTS panel regression tests.
- [x] Run PostgreSQL tests only against a new verified disposable database, never the existing retained test DB or SSB DB.
- [x] Check formatting, targeted static analysis where available, route boundaries, Composer audit baseline, diff whitespace, and browser availability.
- [x] Record actual evidence and risks; stop before Task 13.
