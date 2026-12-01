# CUP Bracket Generation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give LTS admins reusable CUP presets, per-age-group participant limits, generated editable knockout brackets, and a persistent bracket history with match result entry.

**Architecture:** Keep each format and capacity attached to a competition age category. Use fixed CUP presets for one-match knockout and two-leg home-and-away knockout; generate bracket ties from eligible approved entries, create leg matches under each tie, and advance winners from official results. A locked bracket remains readable; it can be reopened only before any result is recorded.

**Tech Stack:** Laravel 10+, PHP 8.4, Filament 5.8.4, Livewire, existing Competition/Category/Round/Match/MatchResult/MatchEvent models.

**Spec:** User-approved CUP design in the conversation dated 2026-11-08. No standalone design document was requested.

## Global Constraints

- LIGA may be selected as a competition type, but league scheduling and standings automation are outside this implementation.
- CUP format, capacity, generated bracket, and lock state are independent for each competition age category.
- Capacity choices are 2, 4, 8, 16, 32, or 64 and limit registrations for that category.
- Only entries whose payment and competition participation have been approved are eligible for generation.
- When fewer teams are approved than the selected capacity, generate a valid bracket and assign byes automatically; the admin may rearrange pairings and byes before locking.
- The bracket stays visible as history after locking and after competition completion. It can be reopened only while no match result exists.
- Enter the match score once as the final score. Extra time is an optional indicator; penalty shoot-out scores are separate and do not affect match or aggregate goals.
- Do not add dependencies. Do not add or run tests unless the user asks to test or verify the implementation.

## Review Focus

- Fewer eligible teams than capacity: assign byes and pair the remaining teams without dropping or duplicating an entry.
- Zero or one eligible team: do not generate a bracket that cannot produce a match.
- Multiple age categories: prevent settings, entrants, ties, and results from crossing category boundaries.
- Locked bracket with a recorded result: keep it visible and reject reopening or participant changes.
- Two-leg tie: calculate aggregate from each leg's final score, use penalties only to resolve a tied aggregate, and do not advance a tied tie without a deciding result.

---

### Task 1: Persist CUP presets and per-category format settings

**Files:**
- Create: `app/Models/CompetitionTemplate.php`
- Create: `database/migrations/*_create_competition_templates_table.php`
- Create: `database/seeders/CompetitionTemplateSeeder.php`
- Create: `app/Models/CompetitionBracket.php`
- Create: `database/migrations/*_create_competition_brackets_table.php`
- Modify: `app/Models/CompetitionCategory.php`
- Create: `database/migrations/*_add_cup_settings_to_competition_categories_table.php`
- Modify: `app/Enums/CompetitionType.php`

**Interfaces:**
- Presets: `cup_single_match` and `cup_home_away`.
- Category settings: selected template, `team_limit`, bracket generation timestamp, and bracket lock timestamp.
- Preserve existing stored type values where possible; expose the admin-facing labels CUP and LIGA without changing unrelated Festival and Friendly behavior.

- [x] Define the two built-in CUP presets and seed them idempotently.
- [x] Add category-level format and capacity fields plus bracket-owned generation and lock timestamps with safe nullable defaults for existing categories.
- [x] Add model relationships, casts, and guards that prevent changing format/capacity after bracket generation.

### Task 2: Add the CUP template and competition setup UI

**Files:**
- Modify: `app/Filament/Lts/Resources/Competitions/Schemas/CompetitionForm.php`
- Modify: `app/Filament/Lts/Resources/Competitions/RelationManagers/CategoriesRelationManager.php`
- Create: `app/Filament/Lts/Resources/CompetitionTemplates/CompetitionTemplateResource.php`
- Create: `app/Filament/Lts/Resources/CompetitionTemplates/Pages/ListCompetitionTemplates.php`
- Create: `app/Filament/Lts/Resources/CompetitionTemplates/Tables/CompetitionTemplatesTable.php`
- Modify: `app/Services/CompetitionEntryLifecycleService.php`

**Interfaces:**
- Competition type selector exposes CUP and LIGA for the requested flow; only CUP exposes CUP setup in this release.
- Each age category selects a CUP preset and a team limit from 2, 4, 8, 16, 32, or 64.

- [x] Show the CUP template presets in the dedicated template module and make them selectable per age category.
- [x] Enforce the configured team limit in the existing SSB registration path, including concurrent submissions.
- [x] Keep existing categories without CUP settings readable and prevent them from being mistaken for configured CUP brackets.

### Task 3: Generate and edit category brackets

**Files:**
- Create: `app/Models/CompetitionBracketTie.php`
- Create: `database/migrations/*_create_competition_bracket_ties_table.php`
- Modify: `app/Models/CompetitionRound.php`
- Modify: `app/Models/CompetitionMatch.php`
- Create: `app/Services/CompetitionBracketService.php`
- Create: `app/Filament/Lts/Resources/Competitions/Brackets/CompetitionBracketResource.php`
- Create: `app/Filament/Lts/Resources/Competitions/Brackets/Pages/ViewCompetitionBracket.php`
- Create: `resources/views/filament/lts/resources/competitions/brackets/view-competition-bracket.blade.php`
- Modify: `app/Providers/Filament/LtsPanelProvider.php`

**Interfaces:**
- `CompetitionBracketService::generate(CompetitionCategory $category, LtsUser $actor): CompetitionBracket`
- `CompetitionBracketService::reorder(CompetitionBracket $bracket, array $positions, LtsUser $actor): void`
- A bracket tie owns the pairing; one-match presets create one match per tie, home-away presets create two leg matches per tie.
- In home-away presets, the second leg reverses home and away teams while the tie retains its original pairing.

- [x] Generate round structure from eligible approved entries and allocate byes when the entrant count is below the configured limit.
- [x] Randomize initial placement, but persist all placements so edits and later history are stable.
- [x] Render each age category's bracket with rounds, team logos/names, bye positions, match states, and a drag-and-drop edit mode before lock.
- [x] Validate that every approved team appears exactly once in the opening round and that all entries belong to the selected category.

### Task 4: Lock, reopen, and preserve bracket history

**Files:**
- Modify: `app/Services/CompetitionBracketService.php`
- Modify: `app/Filament/Lts/Resources/Competitions/Brackets/Pages/ViewCompetitionBracket.php`
- Modify: `app/Models/CompetitionBracketTie.php`

**Interfaces:**
- `CompetitionBracketService::lock(CompetitionBracket $bracket, LtsUser $actor): CompetitionBracket`
- `CompetitionBracketService::reopen(CompetitionBracket $bracket, LtsUser $actor): CompetitionBracket`

- [x] Lock the generated structure after admin confirmation and switch the bracket to read-only display.
- [x] Allow reopening only before any match is scheduled or has a result, event, or lineup; reject structural edits after play begins.
- [x] Keep locked and completed brackets accessible as competition history.

### Task 5: Record match results and resolve knockout ties

**Files:**
- Modify: `database/migrations/*_create_match_results_table.php` via a new additive migration
- Modify: `app/Models/MatchResult.php`
- Modify: `app/Services/MatchResultService.php`
- Modify: `app/Filament/Lts/Resources/Matches/CompetitionMatches/Pages/ViewCompetitionMatchOperations.php`
- Modify: `app/Filament/Lts/Resources/Matches/CompetitionMatches/Schemas/CompetitionMatchOperationsInfolist.php`
- Modify: `app/Filament/Lts/Resources/Matches/CompetitionMatches/RelationManagers/MatchEventsRelationManager.php`
- Modify: `app/Services/CompetitionBracketService.php`

**Interfaces:**
- Store one final home/away score per match, an optional `extra_time_played` flag, and separate optional penalty scores.
- Result entry lists goal scorers only from the two participating teams' eligible competition rosters.

- [x] Add match start/end time and score fields to the shared match modal; enter the final score once, and use the extra-time toggle only to mark that the saved final score includes extra time.
- [x] Add optional penalty controls to the shared result form without adding penalty kicks to the match score.
- [x] Keep penalties separate from goals and aggregate scores; require a deciding outcome before advancing a knockout tie.
- [x] For two-leg ties, compute the aggregate from both final scores; when tied, use the second leg's extra-time final score and then penalties if recorded. Do not apply away goals.
- [x] Update the next-round tie's team only after the deciding result is officially confirmed.
- [x] Keep goal scorer selection limited to the two active teams' verified rosters through match-event entry; record the goal timeline and attach score evidence using private file storage.
- [x] Show both legs, their results, aggregate score, and deciding method in the bracket history; match details expose kickoff and actual times.

## Scope Note

The plan covers CUP setup, generation, editing, locking/history, and match outcome recording as one vertical feature. LIGA automation, group-stage CUP templates, and a user-authored free-form template builder remain out of scope.
