# TASK 18 — MATCH MONITOR & LIVE EXPERIENCE

## Result

**PASS WITH RISKS**

The shared snapshot, public live match detail, and internal read-only Match Monitor are implemented. Focused and adjacent tests pass. Browser and PostgreSQL runtime verification were not performed in this environment; the locked dependency audit continues to report the existing advisory baseline.

## Skills Used

- `brainstorming` — internal architecture decisions; no separate design or plan document was created.
- `codebase-memory` — structural lookup; Task 13–17 additions were not indexed, so source files were inspected directly.
- `reverse-engineer-anything` — source-only investigation was appropriate; no shipped artifact or runtime target was supplied for REA inspection.
- `laravel-specialist`
- `laravel-filament`
- `api-and-interface-design`
- `ui-ux-pro-max`
- `web-design-guidelines`
- `security-and-hardening`
- `test-driven-development`
- `verification-before-completion`
- `documentation-and-adrs` — implementation decision and operational boundaries recorded here.

## Architecture Decision

Use same-origin HTTP polling every 10 seconds on a public Match detail page and native Livewire polling every 10 seconds on the LTS monitor. The existing Task 13 event and Task 14 result workflows remain the only mutation paths. WebSockets, Reverb, Pusher, Redis, and a persisted live-score table were not introduced because the existing match data can be read directly and this feature needs only lightweight refreshes.

## Live Snapshot Service

`App\Services\MatchLiveSnapshotService` is the shared read model for the public match detail, public snapshot endpoint, and internal Match Monitor. It builds explicit arrays from the existing match, event, and confirmed-result models. It does not serialize Eloquent models or mutate match/result/statistics/standings state.

## Snapshot Contract

`GET /matches/{match}/live` returns one compact JSON object containing:

- Match UUID, status/label, and match number.
- Competition, category, and group/round labels.
- Home/away display names and nullable scores.
- Score source state/label, awaiting-official-result flag, and separate penalty tallies.
- Kickoff, venue, polling-required flag, update timestamp, and public-safe event timeline.

The response omits database dumps, event IDs, roster IDs, user/creator data, event notes, player documents, and private profile fields.

## Public Visibility

The endpoint first resolves the match through the existing public-match read service. Draft matches and matches whose competition is not publicly visible return 404. The route is GET-only, uses Laravel `throttle:60,1`, sets `Cache-Control: no-store, private` and `X-Robots-Tag: noindex`, and remains before the generic CMS catch-all.

## Score Semantics

- **LIVE:** event projection score, labeled `Skor sementara`.
- **AWAITING_RESULT:** event projection score, labeled `Menunggu hasil resmi · Skor sementara`, with `awaiting_official_result=true`.
- **COMPLETED:** only a confirmed `MatchResult` supplies the score and `Hasil resmi` label. Penalties are separate.
- **SCHEDULED / POSTPONED / CANCELLED:** no score is returned, so no invented 0–0 is rendered.

## Provisional vs Official

Task 13’s `MatchEventScoreProjection` remains the provisional source. Task 14’s confirmed `MatchResult` remains the only official source. A result discrepancy does not cause the event score to be presented as official. An end-to-end regression confirms the snapshot switches from provisional to official after the existing result-confirmation service completes.

## Event Timeline

The snapshot reuses Task 13’s canonical timeline ordering: minute, stoppage minute with null first, then sequence number. It exposes only the six established event types with Indonesian labels, team display name, player display name, and substitution second-player name where applicable. Own goals identify the actual player and actor team, then explain the beneficiary team; substitutions display OUT → IN. Event notes and roster identifiers remain private.

Completed matches may show a historical timeline; it is not polled.

## Public Polling

The server renders the initial detail state and event timeline. Existing Alpine in `resources/js/app.js` schedules a same-origin `fetch()` every 10 seconds while the snapshot says polling is required. Errors keep the previous snapshot visible and show a small status message. The match index and competition match lists do not poll individual cards.

## Poll Stop Conditions

Polling is required only while the match is LIVE or AWAITING_RESULT. A successful response transitioning to SCHEDULED, POSTPONED, CANCELLED, or COMPLETED stops future scheduling. No page reload or focus movement is used.

## Public Match Experience

The existing `/matches/{match}` page now presents the shared score/status region and event timeline in the existing marketing visual language. Scheduled matches show `vs`; completed matches show the confirmed score as official; provisional score is visually and textually labeled. JavaScript-disabled clients retain the server-rendered state.

## Internal LTS Match Monitor

The new Filament page is registered only in the LTS panel at `/lts/match-monitor`, under `Kompetisi`. It defaults to LIVE, AWAITING_RESULT, upcoming SCHEDULED, then completed matches, caps the list at 60 rows, and provides Competition, Category, and Status filters. It shares snapshot score/event semantics, uses visible-only native Livewire polling, and has a read-only empty state.

## Operations Boundary

The monitor contains no event, status, or result mutation controls. It links to the existing Match Operations page using the same existing match-view visibility. Mutating controls remain in the Task 13/14 workflows and their permission checks.

## Privacy

The public serializer explicitly selects public display values. It does not expose `notes`, creator identities, roster UUIDs, student identifiers, player documents, or private player relations. The endpoint is same-origin and does not expand CORS.

## Authorization

The public route requires no login but enforces Task 17 public visibility. The internal page requires an active `LtsUser` with `matches.view`; Platform and Tenant guards/permissions were not changed. Existing operations links and actions retain their own permission gates.

## Performance

The monitor returns at most 60 matches. Event-score aggregation for the monitor uses one grouped query rather than one projection query per match. Related competition, participant, venue, result, and relevant timeline data are eager loaded. Scheduled matches do not load event/player timeline relations. The public detail reads one match and its bounded event timeline. No cache or persistent snapshot layer was added.

## Accessibility / Responsive

The scoreboard uses a responsive, wrapping team layout with tabular score numerals, visible score/status labels, a limited polite live region for the score, semantic ordered event lists, visible update/error states, and no rapid animation. The LTS monitor uses responsive grid filters and cards with wrapped team names and focus-visible links. Source markup was reviewed; browser keyboard/touch behavior was not runtime-tested.

## Database Changes

**NONE.** No migrations, tables, or polling metadata were added.

## Tests

- New `MatchLiveSnapshotTest`: 9 passed (63 assertions), including provisional/official/scheduled semantics, penalties, own-goal team attribution, canonical event order, privacy exclusions, endpoint visibility/cache headers/no-write behavior, detail rendering, no mass polling, LTS permission, panel boundary, and read-only UI.
- Bounded public/CMS/match/statistics/panel regression command: **131 passed, 2 skipped (592 assertions)**.
- Follow-up Task 12/14 match and result test command, including provisional-to-official snapshot transition: **42 passed (138 assertions)**.
- PHP formatting: targeted Pint command passed.
- All test runs use PHPUnit’s configured SQLite `:memory:` database. No populated `ssb` database was used.

## Browser Verification

**NOT PERFORMED.** No browser/CDP target or endpoint was provided/configured for this session. No browser tooling was installed.

## Frontend Build

`npm run build` — **PASSED** with the existing Vite/Tailwind toolchain.

## Dependencies

**NONE ADDED.** Existing Alpine.js and Livewire were reused; no lockfile or package manifest change was made for Task 18.

## Composer Security Status

`composer audit --locked --no-interaction` reports **9 advisories across 5 packages**, matching the existing Task 17 baseline. No dependency update was attempted.

## CMS / Public Regression

`PublicCompetitionExperienceTest`, `PublicCmsTest`, and `CmsPublicationRulesTest` passed after updating the existing live-detail assertion to the Task 18 `Skor sementara` wording. The route continues to precede the generic CMS catch-all.

## Platform / Tenant Boundaries

`LtsPanelSeparationTest` and `PlatformTenantAuthorizationTest` passed. The Match Monitor is registered only in `/lts`; no Platform, Tenant, `platform_users`, or shared `users` authorization changes were made.

## Known Risks

- PostgreSQL is the configured development default, but runtime PostgreSQL verification was **NOT PERFORMED**. PHPUnit uses isolated in-memory SQLite; this is not evidence of PostgreSQL runtime compatibility.
- Browser rendering, keyboard/touch interaction, and real 10-second polling were not exercised in a browser.
- The locked dependency audit reports the existing nine advisories.
- Three unrelated legacy failures documented in Task 17 remain outside Task 18: two marketing-site expectations and one SSB notification-template failure. They were not changed here.

## Input for Task 19

No finance or notification functionality was introduced. Task 19 can proceed under its own prompt; it should use its own read/write boundaries and must not treat provisional event scores as official results.

## Files Changed

- `app/Http/Controllers/PublicMatchController.php`
- `app/Services/MatchLiveSnapshotService.php`
- `app/Services/MatchEventScoreProjection.php`
- `app/Filament/Lts/Pages/MatchMonitor.php`
- `app/Providers/Filament/LtsPanelProvider.php`
- `routes/web.php`
- `resources/js/app.js`
- `resources/views/matches/show.blade.php`
- `resources/views/components/football/match-live-monitor.blade.php`
- `resources/views/filament/lts/pages/match-monitor.blade.php`
- `tests/Feature/MatchLiveSnapshotTest.php`
- `tests/Feature/PublicCompetitionExperienceTest.php`
- `tests/Feature/LtsMatchResultTest.php`
- `docs/implementation/TASK-18-LTS-MATCH-MONITOR.md`

## Commit / Push

**NONE**
