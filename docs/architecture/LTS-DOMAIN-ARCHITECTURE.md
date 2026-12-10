# Liga Top Skor — Domain, Naming & Information Architecture

**Status:** Task 02 architecture baseline  
**Baseline:** Accepted Task 01 audit and current repository source, reviewed 26 October 2026.  
**Scope:** Architecture decisions for Tasks 03–21. This document defines future direction; it does not describe already implemented LTS competition functionality.

**Product decision update (29 October 2026):** The LTS CMS Gallery module and its public gallery routes/homepage section have been retired. Gallery tables remain in the database to preserve existing records; no gallery data is deleted. Academy activity photos and product image galleries are separate features and remain in place.

## 1. Executive Decision

This repository is the intended Liga Top Skor codebase, but the existing SIMS-SSB academy subsystem remains its own bounded context. LTS competition entities will be project-owned and independent. Existing academy records can be linked or used as migration inputs only through an explicit, reviewed mapping.

The canonical model is: Clubs own player affiliations through dated `PlayerClubMembership` history; Competitions contain Categories; a Club enters a Category through one or more named `CompetitionEntry` records; each Entry has a `CompetitionRoster`; one `Match` has two structured Entries and owns its official state and score; `MatchEvent` records goal/card attribution; standings, top scorers, and discipline are derived projections.

The LTS dashboard is one product shell with modules. Its future modules should follow the existing Tenant/SSB panel when that baseline is strong. The public experience can be more editorial while sharing Liga Top Skor’s visual language. Competition, CMS, finance, and platform administration are modules of the same product, not separate product identities.

The preferred Indonesian administrative region provider candidate is `aliziodev/laravel-wilayah`, behind a project-owned boundary. This is a candidate, not an installation or an unconditional final dependency. Its data provenance, code stability, current package constraints, migration footprint, and maintenance must be checked at Task 05 before adoption.

## 2. Existing vs Target Boundary

The accepted Task 01 audit establishes the repository as the LTS base. Current source evidence confirms that academy concepts are tenant-scoped: `Tournament` belongs to a Tenant and optionally an `AgeClass`; `TournamentTeam` belongs to a Tournament and may reference a `Squad`; `TournamentRoster` links a TournamentTeam to a Student; `TournamentMatch` has one TournamentTeam, a free-text opponent, and score fields. These are not equivalent to the target multi-club competition domain.

| Existing concept | LTS target concept | Classification and future direction | Evidence / risk |
|---|---|---|---|
| `Tenant` | `Club` | **KEEP SEPARATE; OPTIONAL LINK.** A Club can optionally link to a Tenant after identity is verified. Never assume every Club has a Tenant or that one record can replace the other. | `Tenant` is the academy account and data-isolation boundary (`app/Models/Tenant.php`); LTS Club is a competition-facing organization. High risk if conflated. |
| `Student` | `Player` | **KEEP SEPARATE; OPTIONAL LINK; POTENTIAL MIGRATION SOURCE.** Player is independent master identity. A verified Student link may be recorded; migration requires identity resolution and PII review. | Student has tenant ownership, admission/player statuses, guardians, phone, identity and fee-related workflows (`app/Models/Student.php`, `docs/01-architecture/ERD_LIGA-TOP-SKOR.md`). Do not blindly copy. |
| `Squad` | Club team / `CompetitionEntry` | **KEEP SEPARATE; POTENTIAL MIGRATION INPUT.** Squad is an academy training group. It may provide source data for an entry, but is neither a Club nor an Entry. | `Squad` is tenant/age-class scoped and has academy membership, coach, schedule, and progression relations (`app/Models/Squad.php`). |
| `AgeClass` | `CompetitionCategory` | **KEEP SEPARATE; POTENTIAL MIGRATION INPUT.** Category is owned by a Competition. An age class may inform a category mapping, never be its authority. | `AgeClass` belongs to Tenant and has academy-specific uniqueness (`app/Models/AgeClass.php`). |
| `Tournament` | `Competition` | **POTENTIAL MIGRATION SOURCE.** Preserve as legacy source until rows and lifecycle are reviewed; no rename/reuse as canonical model. | Tenant tournament includes date, status, location and optional AgeClass; it does not establish the target lifecycle or categories (`app/Models/Tournament.php`). |
| `TournamentTeam` | `CompetitionEntry` | **POTENTIAL MIGRATION SOURCE.** Map a record only when its Club, Category and display name can be verified. It is not a Club. | It references one Tournament and optionally a Squad (`app/Models/TournamentTeam.php`). |
| `TournamentRoster` | `CompetitionRoster` | **POTENTIAL MIGRATION SOURCE.** Map only after Student-to-Player identity and eligibility review. | Current unique conceptual pair is TournamentTeam + Student; target references Entry + Player (`app/Models/TournamentRoster.php`). |
| `TournamentMatch` | `Match` | **POTENTIAL MIGRATION SOURCE.** Legacy score/date can be imported only where both participants and category can be resolved. Unresolved free-text opponents require review. | Current record stores one team and `opponent` string, not two structured participants (`app/Models/TournamentMatch.php`). |
| `HomeBanner` | LTS `Banner` | **KEEP SEPARATE; POTENTIAL MEDIA COPY ONLY.** Academy/PWA banner content does not become public LTS content by class-name similarity. | `HomeBanner` is tenant-owned academy content; LTS banners belong to central CMS (`app/Models/HomeBanner.php`). |
| `Announcement` | News/CMS | **KEEP SEPARATE.** Operational announcements and recipient-targeted notifications are not public editorial articles. | `Announcement` and announcement targets are tenant scoped and operational (`app/Models/Announcement.php`). |
| Static `NewsArticles` | `NewsArticle` | **POTENTIAL MIGRATION SOURCE.** Editorial text/images may be copied after attribution, slug, rights, and publication review. | Public news source is static controller/view data, not an admin-managed CMS record (see Task 01 and `app/Http/Controllers/HomeController.php`). |
| Academy finance | Competition Finance | **KEEP SEPARATE.** Separate ledgers, obligations, permissions and reconciliation. An integration must be explicitly defined. | Academy billing is student/tenant-oriented (`app/Models/FinanceBill.php`, `app/Models/FinancePayment.php`). |
| BTN provider workflows | Competition Finance | **KEEP SEPARATE.** A future provider adapter may support competition payments only after a separate accounting/provider contract. Do not equate existing BTN payer or VA state with competition invoices. | Existing BTN lifecycle is coupled to academy payment attempts and tenant/provider controls (`docs/01-architecture/ERD_LIGA-TOP-SKOR.md`, BTN contract docs). |

No existing academy entity is designated **SAFE REUSE** as canonical LTS business truth. No evidence currently justifies deprecating academy concepts. Any migration is additive and reviewed; existing operations continue under the academy context.

## 3. Bounded Contexts

| Context | Owns |
|---|---|
| **Platform** | LTS admin shell, LTS users/roles/permissions, global settings, LTS Regions/Zones, Venues, and the administrative-region integration boundary. |
| **Club & Player** | Club identity and officials; Player identity/documents/verification; dated club membership/history; transfer workflow and audit. |
| **Competition** | Competition, CompetitionCategory, CompetitionEntry/registration lifecycle, roster eligibility, groups, rounds and knockout/bracket configuration. |
| **Match** | Schedule, structured home/away participants, venue, lineup, lifecycle, events, official score and result corrections. |
| **Statistics** | Rebuildable standings, points, goals, top scorers, cards, discipline, player and club statistics. |
| **Competition Finance** | Competition-specific fees, invoices, payment obligations and reconciliation. It does not own academy tuition or BTN provider state. |
| **CMS** | NewsArticle, NewsCategory, Banner, Page, Sponsor/Partner, publishing and media references. It is a module inside the LTS dashboard. |
| **Public Experience** | Public rendering and read models for home, news, competitions, matches, clubs and CMS pages. It does not own business truth. |
| **Inherited Academy (SIMS-SSB)** | Existing Tenant, Student, Squad, academy tournament, attendance, tuition, BTN, PWA and operational workflows. Remains bounded and independently governed. |

## 4. Canonical Vocabulary

Tasks 03–21 use these meanings consistently:

- **Club**: competition-facing organization eligible to participate; may be an SSB, academy, football club, or other approved organization. It can exist without an academy account.
- **Player**: LTS identity for a football participant, independent of a Competition and of academy Student ownership.
- **PlayerClubMembership**: dated relationship recording a Player’s club history. Current membership is the active interval; transfers do not erase earlier intervals.
- **Competition**: one organized football event/season with a type. Liga, tournament, festival, and (by default) friendly are types, not separate domain engines.
- **CompetitionCategory**: a category within a Competition, such as U8/U10/U12/U14. It is not `AgeClass`.
- **CompetitionEntry**: one Club’s participation in one CompetitionCategory, with its own registration lifecycle and display name. One Club may have multiple Entries in a category.
- **CompetitionRoster**: Entry-specific Player participation and eligibility records; references Player master data.
- **Match**: the sole canonical scheduled/played contest between two structured Entries. “Fixture”, “game”, and “pertandingan” are UI language, not alternative entities.
- **MatchEvent**: factual match event record for goals/cards and later approved event types.
- **Official result**: the authoritative score and result state owned by Match. Events attribute facts and support statistics, but do not silently overwrite the score.
- **Projection**: recalculable read model such as standings, top scorers, or discipline; never a second manually editable truth.
- **Administrative region**: Indonesian province/regency-or-city/district/village hierarchy from the selected region dataset.
- **LTS Region / LTS Zone**: LTS-owned operational groupings for competition administration; not Indonesian administrative entities.
- **Academy**: the inherited SIMS-SSB Tenant context. Do not use as a synonym for Club.

Use technical names in code and the Indonesian labels `Klub`, `Pemain`, `Kompetisi`, `Kategori`, `Peserta`, `Skuad Kompetisi`, `Pertandingan`, `Wilayah LTS`, and `Zona LTS` in admin/public copy as appropriate. “Tim” may be a human-facing label for an Entry’s display name, but the canonical model remains `CompetitionEntry`.

## 5. Entity Responsibilities

| Entity | Responsibility / boundary |
|---|---|
| `Club` | Canonical organization identity, public profile, contact and address; optional Tenant link; zero or more Officials and Players through memberships. |
| `ClubOfficial` | Person’s club role/contact and effective period; does not become a Platform user automatically. |
| `Player` | LTS identity, personal football profile, status and media; independent of current club and any one competition. Sensitive documents are separately controlled. |
| `PlayerDocument` / `PlayerVerification` | Document metadata/file reference and explicit review decision/audit. Verification status is not inferred from file presence. |
| `PlayerClubMembership` | Player–Club relationship with start/end/status and audit; source for current and historical affiliations. |
| `PlayerTransfer` | Optional request/decision workflow if transfer approvals are required. It records intent and audit; membership intervals remain affiliation truth. |
| `Competition` | Name, type, season/dates, lifecycle and shared rules/configuration. |
| `CompetitionCategory` | Competition-owned age/division/category rules. |
| `CompetitionEntry` | Club’s registered participant in one Category, status and display name (e.g. “U12 A”, “U12 B”). A Club can have multiple Entries. |
| `CompetitionRoster` | Entry-specific Player participation, jersey/position/captain/eligibility/approval and competition-specific notes. It is not another Player profile. |
| `CompetitionGroup` / `CompetitionRound` | Category-scoped scheduling/format structures; knockout configuration belongs to the competition format, not a second Match type. |
| `Match` | Two distinct Entries, Category, optional Group/Round, time, venue, status, official score/result and correction audit. |
| `MatchEvent` | Goal/card/substitution attribution with time and relevant Player/Entry/side; event facts are distinct from official score. |
| `Venue` | Reusable place and address/location data; a Match references a Venue rather than copying venue address. |
| `LtsRegion` / `LtsZone` | LTS grouping hierarchy and explicit mapping from administrative area codes to Zones. |
| `NewsArticle` / `NewsCategory` | Published editorial content and its category. Start with one category per article unless requirements establish a multi-tag workflow. |
| `Banner` | LTS-managed public promotional/banner content, distinct from academy HomeBanner. |
| `Page` | Simple CMS page content and slug; no page-builder engine is assumed. |
| `Sponsor` | Sponsor/partner identity, presentation and optional active period. |
| Competition finance records | Competition-owned obligations, invoices/payments and reconciliation; provider integration is an adapter boundary. |

## 6. Target Relationships

```mermaid
erDiagram
  TENANT o|--o| CLUB : optional_verified_link
  CLUB ||--o{ CLUB_OFFICIAL : has
  PLAYER ||--o{ PLAYER_CLUB_MEMBERSHIP : history
  CLUB ||--o{ PLAYER_CLUB_MEMBERSHIP : affiliation
  STUDENT o|--o| PLAYER : optional_verified_link
  COMPETITION ||--|{ COMPETITION_CATEGORY : defines
  CLUB ||--o{ COMPETITION_ENTRY : enters
  COMPETITION_CATEGORY ||--o{ COMPETITION_ENTRY : accepts
  COMPETITION_ENTRY ||--o{ COMPETITION_ROSTER : lists
  PLAYER ||--o{ COMPETITION_ROSTER : participates
  COMPETITION_CATEGORY ||--o{ MATCH : scopes
  COMPETITION_ENTRY ||--o{ MATCH : home_or_away
  VENUE o|--o{ MATCH : hosts
  MATCH ||--o{ MATCH_EVENT : records
  PLAYER o|--o{ MATCH_EVENT : attributed_to
```

Relationship rules:

1. `Club.tenant_id` is optional. A Club can exist and enter competitions without a Tenant. Link only after verified organization identity; do not infer from matching names.
2. `Player.student_id` is an optional integration link only after identity resolution. If linked, Player is LTS identity truth and Student remains academy workflow truth. Do not duplicate or merge the records.
3. Membership history is represented by Player–Club intervals. The normal policy is at most one current primary Club at once; loans/dual affiliations require an explicit policy before they are modeled.
4. A Competition owns one or more Categories. An Entry belongs to a Club and one Category (and therefore its parent Competition); do not store competing copies of the Competition relationship without a demonstrated need.
5. Multiple Entries per Club/category are allowed. Do not impose a unique `(club_id, competition_category_id)` constraint. Entry display names distinguish teams.
6. A CompetitionRoster row belongs to one Entry and one Player. The same Player cannot appear twice in the same Entry roster. Roster-specific fields do not mutate Player master identity.
7. A Match belongs to one Category and references two distinct Entries from that Category. It may optionally belong to a Group/Round and reference a Venue. One-off friendlies should use `Competition(type=FRIENDLY)` and the same Entry/Match model by default; do not add a separate FriendlyMatch engine. Revisit only if a proven use case cannot fit.
8. Match home/away are structured Entry references, never a free-text opponent in new LTS data. Match schedule is owned by Match; Venue location is owned by Venue.
9. A MatchEvent belongs to one Match. Player attribution is optional where the event type requires it; attributed players must be valid participants/eligible roster members under the competition rules.
10. CMS relations to Club/Competition are optional explicit foreign keys when editorial context needs them. Avoid polymorphic links or duplicate titles/records without a clear use case.

## 7. Source-of-Truth Matrix

| Business fact | Sole authority | Derived/secondary use |
|---|---|---|
| Club identity/profile | `Club` | Public Club page is a projection. Optional Tenant link does not change ownership. |
| Player identity/profile | `Player` | Student link is an integration reference only. |
| Current and historical Club affiliation | `PlayerClubMembership` intervals | `Player.current_club` may be a query/projection, not independent editable truth. |
| Transfer request/approval audit | `PlayerTransfer` if workflow is approved | Membership transitions remain affiliation truth. |
| Competition definition/type | `Competition` | Public cards/pages project it. |
| Competition category | `CompetitionCategory` | Filters and labels project it. |
| Participation/registration | `CompetitionEntry` | An approved Entry is an active participant. |
| Competition roster | `CompetitionRoster` | Public roster visibility is policy-controlled projection. |
| Match lifecycle and official score | `Match` | Public result and match monitor project it. |
| Goal/card attribution | `MatchEvent` | Event records feed statistics; they do not become another score authority. |
| Standings/points | Derived projection from eligible official Match results and competition rules | Rebuildable; do not manually edit as business truth. |
| Top scorers/goals | Derived projection from qualifying MatchEvents and rule handling | Rebuildable; own-goal attribution rules must be explicit. |
| Cards/discipline/player/team statistics | Derived projection from events and competition rules | Rebuildable. |
| Competition money | Competition Finance records | Provider response is evidence/reconciliation input, not the invoice ledger. |
| News | `NewsArticle` | Public page is a projection. |
| Administrative names/hierarchy/codes | Selected region provider dataset | Project adapter exposes stable codes and normalized lookup. |
| Club/Venue street address | Owning Club or Venue address fields | Administrative codes reference provider data; display labels are looked up. |
| LTS Region/Zone membership | LTS-owned mapping/assignment | Region/Zone names and IDs are not provider administrative data. |

## 8. Legacy Mapping

See the evidence and classification detail in §2. In summary, Tenant, Student, Squad, AgeClass, HomeBanner, Announcement, Academy Finance and BTN stay separate. Tenant↔Club and Student↔Player may have optional verified links. Tournament, TournamentTeam, TournamentRoster and TournamentMatch are potential migration sources only. Static NewsArticles are a potential editorial content migration source. No mapping authorizes deletion, rename, direct reuse, or automatic data copy.

## 9. Domain Invariants

These are future domain rules, not constraints implemented in this task:

- A Club has its own identity and can exist without a Tenant.
- A Player identity is not created again because the player joins another Club, Competition, or Entry.
- A transfer preserves historical PlayerClubMembership intervals; closing an interval does not delete it.
- A CompetitionEntry belongs to exactly one Club and one CompetitionCategory; category implies its Competition.
- Multiple Entries for one Club in one Category are valid.
- A CompetitionRoster references one valid Player and one Entry; duplicate Player membership in the same Entry is rejected.
- An approved roster row references a valid Player and satisfies the Competition’s eligibility rules.
- Match home and away Entries differ and both belong to the Match’s Category/Competition.
- New LTS Matches have two structured participants; a free-text opponent is not valid competition participant data.
- A MatchEvent always belongs to a Match. Where the type requires Player attribution, the Player must be eligible/associated with a Match participant according to rules.
- Only eligible completed/finished Matches affect standings. Cancelled, postponed, or otherwise excluded Matches do not count by default.
- Match owns official score and result; corrections are auditable. MatchEvents can be reconciled against score and surface a mismatch, but a mismatch must not block an authorized official score correction.
- Standings consume official Match results and Competition rules. Top scorers and discipline consume eligible MatchEvents and explicit rules.
- Event-derived projections can be rebuilt; they cannot drift as separately edited truth.
- Competition region grouping never substitutes for Indonesian administrative area; Zone assignment is governed by LTS mapping/assignment.
- Competition Finance cannot silently post into academy tuition/BTN accounting.
- Tenant-scoped academy records remain within their tenant authorization boundary even when optionally linked to LTS records.

## 10. Indonesian Administrative Region Architecture

Represent the Indonesian hierarchy as Province → Regency/City → District → Village. Use stable provider codes for relationships and data exchange; names are display values that can change. Provide searchable cascading selection so a user selects a valid child of its parent. Village and postal code are optional where source/real-world coverage is incomplete.

Do not persist only free-text province/city/district names for new standardized LTS addresses. Keep street/address lines free text. Do not assume legacy academy address fields are clean enough to backfill without normalization and review. Existing `TenantLocation` currently stores province, city, district and postal code as text and Google Maps metadata (`app/Models/TenantLocation.php`); Task 05 must migrate/additive-map only with explicit compatibility handling.

## 11. Address Architecture

Use a small address shape on the owning entity rather than a generalized polymorphic address engine. A Club can have its primary address and, if required by verified workflows, separately modeled branches/locations; a Venue has its own address. Suggested conceptual fields are `address_line`, `province_code`, `regency_code`, `district_code`, `village_code`, `postal_code`, and optional latitude/longitude. Do not fix database types or provider table names in this architecture document.

Region names are looked up through the provider adapter at display time or through a controlled cache; do not persist competing free-text copies as authoritative values. Retain formatted address/provider place metadata only when it has a specific UX/integration purpose. A Match references a Venue, not a copied address. Club’s primary address and LTS Zone assignment are related but distinct facts.

## 12. LTS Region / Zone Architecture

- `LtsRegion` and `LtsZone` are LTS business/operational groupings, not Indonesia’s official administrative objects.
- A Region contains Zones. A Zone maps to one or more provider regency/city codes through an explicit LTS-owned mapping (conceptual join table `lts_zone_regencies`).
- Club Zone assignment is a governed LTS operational fact. A default can be derived from the Club primary address mapping, but allow an audited override when policy requires it; show the discrepancy for review.
- Venue and Match do not inherit Zone merely because their address is in the same city. Resolve through explicit ownership/competition policy.
- Do not build GIS polygons or arbitrary geographic rules without a demonstrated need. Names and mapping changes require audit and must not rewrite administrative region hierarchy.

## 13. Region Provider Strategy

Preferred candidate: [`aliziodev/laravel-wilayah`](https://packagist.org/packages/aliziodev/laravel-wilayah), subject to Task 05 verification. Its published package metadata advertises Indonesian province/regency/city/district/village support, Laravel 11–13 and PHP 8.2/8.3 compatibility, PostgreSQL support and MIT licensing; its README describes package-provided migrations/models and an upstream-data update process ([README](https://github.com/aliziodev/laravel-wilayah#readme)). Packagist listed v1.0.73 dated 20 September 2026 when reviewed 26 October 2026. These are publisher claims, not an independent data-quality or security audit.

The package publishes its own tables/models, so Task 05 must check migration/table collision, canonical code stability, source data terms/provenance, update process, supported hierarchy, deletion/change behavior, security advisories, maintenance, package constraints, and PostgreSQL 16 compatibility before installation. The project should consume it through a small `AdministrativeRegionProvider` boundary/repository; do not expose vendor Eloquent classes in Club/Venue or public contracts. Keep LTS Region/Zone separate from provider tables. No package has been installed in Task 02.

## 14. Admin Information Architecture

One LTS admin shell; modules live within it. Follow the Tenant/SSB panel shell as the visual and interaction baseline where strong; keep platform-wide access/administration permissions distinct from module data permissions. The inherited Platform panel may retain its operational security scope, but LTS module pages must not introduce unrelated visual systems.

Proposed primary navigation:

1. **Overview**
2. **Competitions** — Competitions, Categories, Entries, Groups/Rounds, Matches, Results, Standings, Top Scorers
3. **Clubs & Players** — Clubs, Officials, Players, Documents/Verification, Membership/Transfers
4. **CMS** — News, Categories, Banners, Pages, Galleries, Sponsors/Partners
5. **Venues & Regions** — Venues, LTS Regions/Zones, administrative address lookup
6. **Competition Finance** — only after its workflow is defined
7. **Users & Access** — users, roles, permissions, global settings (authorized Platform operators)

A Match may be opened from Competition, calendar/monitor, or search, but all paths resolve to the same Match record. Competition detail tabs may be Overview, Matches, Results, Standings, Top Scorers, Teams/Entries, and Settings. Search, filters, breadcrumbs, page headings and status treatments should be shared patterns.

## 15. Public Information Architecture

Target routes/pages and primary navigation are:

- **Home** — brand hero and curated sections linking to current competitions, recent news, upcoming/recent matches and clubs; no duplicate full data registries on the homepage.
- **News Index**, **News Category**, **News Detail**.
- **Competition Index**, **Competition Detail**, with category/season context.
- Competition subviews: **Matches**, **Results**, **Standings**, **Top Scorers**, **Teams/Entries**.
- **Matches Index** and **Match Detail**.
- **Clubs Index** and **Club Detail**.
- **About**, **Contact**, and **Generic CMS Page**.

Public pages are read-only projections of canonical data/CMS. Do not fabricate standings, schedules, results, scorers, rosters, club details or article metadata when the backing record does not exist. Preserve current public routes during transition. Task 01 reports existing public `/news/{slug}`, `/berita/{slug}` and `/ssb/{slug}` patterns; Task 07 should map aliases/redirects after slug and SEO review. Reserve prefixes such as `news`, `competitions`, `matches`, `clubs`, `about`, and `contact` before introducing a generic CMS slug catch-all.

## 16. CMS Architecture

CMS is a module in the LTS admin. Core records: `NewsArticle`, `NewsCategory`, `Banner`, `Page`, and `Sponsor`/Partner. Use explicit, optional `club_id` and `competition_id` article links when useful. Start with one primary category per article; do not introduce a tag taxonomy or page-builder without a confirmed workflow. CMS media must have controlled storage, visibility, attribution/alt text, and publishing lifecycle; prefer existing media capability after its usage/configuration is reviewed. The retired gallery tables are legacy storage only and have no active admin or public consumer.

Public routes resolve CMS entries with collision-safe slugs; CMS must not shadow reserved competition/news/club routes. Existing hardcoded content is a migration input, not live CMS truth. News publish dates, authorship, image rights and legacy slug redirects must be handled during content migration.

## 17. UI Design System Rules

The accepted Task 01 UI addendum identifies the Tenant/SSB dashboard as the strongest admin baseline: grouped sidebar navigation, account identity area, responsive sidebar, toolbar/search/notifications and Filament resource primitives. Preserve these strong patterns. Platform panel differences are a permission/context boundary, not a reason for each LTS module to invent a new design system.

Use one LTS product design system across admin modules: shared colors/tokens, typography roles, spacing, radii, borders, shadows, icon language, control hierarchy, semantic status colors, empty/loading states and responsive behavior. Standardize repeated literals in a later UI implementation task; do not infer arbitrary replacement values from this architecture document.

The public site may remain more editorial, spacious and image-led while using Liga Top Skor blue/red identity, typography discipline, spacing, radii, controls, semantic colors and overall polish. Preserve the strong public navbar, mobile drawer, responsive grids, image-led editorial cards, content hierarchy, max-width containers and reduced-motion foundation from Task 01. Prefer REUSE → EXTEND → STANDARDIZE → CREATE. Improve poor mobile/accessibility/inconsistent patterns within the product visual language; do not redesign a good component just because another style is possible. Dense match operations may use tighter information layout but keep the same token/control system.

## 18. Dependency / Package Strategy

Choose the smallest supported tool that provides needed behavior: existing capability → native Laravel/Filament → maintained third-party library → thin project abstraction → custom implementation. Core LTS lifecycle, eligibility, result, standings and statistics rules remain project-owned. Use adapters where provider coupling matters (region data, payment, storage, geocoding); avoid ceremony for trivial internal helpers. Verify package compatibility, maintenance/releases, security, license, footprint, conflicts and current equivalent capability before any future install.

## 19. Dependency Candidate Table

| Capability | Existing support in repository | Candidate library / approach | Need? | Install task | Reason / gate |
|---|---|---|---|---|---|
| Indonesian administrative regions | Legacy address text plus custom Google Maps picker; no standardized administrative region provider found. | Preferred candidate `aliziodev/laravel-wilayah`, behind project adapter. | Yes, for normalized LTS addresses and cascading selection. | Task 05, only after verification. | Provider hierarchy/codes reduce inconsistent manual names; validate source data, table/migration effects, updates, PG compatibility and maintenance first. |
| Media handling | `filament/spatie-laravel-media-library-plugin` is declared; S3 Flysystem is declared. Existing models also use explicit path/storage helpers. | Reuse current storage/media options after checking actual integration and access requirements. | Needed for CMS media; existing support likely sufficient. | No new package assumed; evaluate in Task 06. | Avoid parallel media abstractions; verify public/private visibility, conversions, cleanup and S3 configuration. |
| Image processing | `intervention/image` is declared and used by `app/Support/ImageOptimizer.php` for WebP conversion; image storage uses project helpers. | Existing Intervention integration. | Yes, image resizing/conversion is already used. | None. | Extend only after confirming media workflows and supported processing. |
| Import/export | `maatwebsite/excel` is declared and used by multiple academy import/export controllers. | Existing Excel package or Filament/native export where sufficient. | Likely for bulk competition/roster operations; confirm workflows. | None by default. | Reuse existing installed capability; do not treat academy import behavior as LTS domain truth. |
| SEO/schema metadata | Blade public views; no dedicated SEO package identified in direct dependencies. | Native Blade metadata helpers/components and explicit structured metadata; package only if sitemap/schema needs justify it. | Basic metadata yes; extra package unknown. | None now; reassess Task 07. | Keep metadata tied to canonical records and safe slug/canonical URL rules. |
| Search | Filament search and `charrafimed/global-search-modal` are declared; PostgreSQL is configured. No dedicated public search engine identified. | Existing Filament/global search; PostgreSQL-native search/indexing first. | Admin search yes; public global search depends on requirement. | None now. | No external search service until scale/features justify operational cost. |
| Geocoding/maps | Custom Google Maps picker (`resources/js/ssb-google-map-picker.js`) and map embeds; no geocoding package identified. TenantLocation has Maps IDs/coordinates. | Keep provider integration behind a small boundary; continue manual coordinates/address when unavailable. | Optional; map display is evidenced, automated geocoding need is not. | None. | Review API key exposure, provider terms/cost, privacy, quota and fallback before expanding. |

Package facts above reflect `composer.json` and source found at review time. A future installation requires fresh version/security/compatibility checks; Task 02 does not install or lock dependency versions.

## 20. Naming Convention

Use singular PascalCase PHP model names, plural snake_case table names, and the same canonical terms across services, policies, routes and documentation. `LtsRegion`/`LtsZone` avoid ambiguity with administrative provider regions. Admin labels below are target labels, not current UI claims.

| Concept | PHP Model | DB table (proposed) | Admin label | Public label | Source of truth | Notes |
|---|---|---|---|---|---|---|
| Club | `Club` | `clubs` | Klub | Klub | Club | Optional Tenant link. |
| Club Official | `ClubOfficial` | `club_officials` | Pengurus Klub | Pengurus | ClubOfficial | Effective role/contact. |
| Player | `Player` | `players` | Pemain | Pemain | Player | Optional verified Student link. |
| Player Document | `PlayerDocument` | `player_documents` | Dokumen Pemain | — | PlayerDocument | Access-controlled file metadata. |
| Player Verification | `PlayerVerification` | `player_verifications` | Verifikasi Pemain | — | PlayerVerification | Explicit decision and audit. |
| Player Club Membership | `PlayerClubMembership` | `player_club_memberships` | Riwayat Klub | Klub Pemain | Membership intervals | Preserves history. |
| Player Transfer | `PlayerTransfer` | `player_transfers` | Transfer Pemain | — | Transfer workflow record | Add only if approval workflow is needed. |
| Competition | `Competition` | `competitions` | Kompetisi | Kompetisi | Competition | Includes type; no separate tournament engine. |
| Competition Category | `CompetitionCategory` | `competition_categories` | Kategori | Kategori | CompetitionCategory | Competition-owned. |
| Competition Entry | `CompetitionEntry` | `competition_entries` | Peserta / Tim | Tim Peserta | CompetitionEntry | Club + Category + display name/status. |
| Competition Roster | `CompetitionRoster` | `competition_rosters` | Daftar Pemain | Skuad | CompetitionRoster | Entry-to-Player membership. |
| Competition Group | `CompetitionGroup` | `competition_groups` | Grup | Grup | CompetitionGroup | Category scoped. |
| Competition Round | `CompetitionRound` | `competition_rounds` | Babak | Babak | CompetitionRound | Category/format scoped. |
| Match | `Match` | `matches` | Pertandingan | Pertandingan | Match | Structured home/away Entries. |
| Match Event | `MatchEvent` | `match_events` | Peristiwa Pertandingan | Peristiwa | MatchEvent | Goal/card facts. |
| Venue | `Venue` | `venues` | Venue / Lapangan | Lapangan | Venue | Owns its address/location. |
| Administrative region | Provider model via adapter | Provider-owned tables | Provinsi/Kota/Kecamatan/Desa | Display hierarchy | Provider dataset | Not an LTS Region. |
| LTS Region | `LtsRegion` | `lts_regions` | Wilayah LTS | Wilayah | LtsRegion | LTS operational grouping. |
| LTS Zone | `LtsZone` | `lts_zones` | Zona LTS | Zona | LtsZone | Maps to regency/city codes. |
| Zone coverage | Project-owned mapping model/table | `lts_zone_regencies` | Cakupan Zona | — | LTS mapping | Stores administrative codes, not duplicate names. |
| News Article | `NewsArticle` | `news_articles` | Berita | Berita | NewsArticle | Optional explicit Club/Competition links. |
| News Category | `NewsCategory` | `news_categories` | Kategori Berita | Kategori | NewsCategory | One primary category initially. |
| Banner | `Banner` | `banners` | Banner | Banner | Banner | LTS CMS-owned, separate from HomeBanner. |
| Page | `Page` | `pages` | Halaman | Page title | Page | Reserved slug rules. |
| Sponsor/Partner | `Sponsor` | `sponsors` | Sponsor / Mitra | Sponsor / Mitra | Sponsor | Public visibility/period controlled. |
| Competition invoice/payment | `CompetitionInvoice` / `CompetitionPayment` (subject to workflow design) | `competition_invoices` / `competition_payments` | Tagihan/Pembayaran Kompetisi | — | Competition Finance | Keep separate from academy finance and provider event records. |

Names/table shapes are conceptual guidance, not a schema specification. Task-specific review may refine fields while preserving vocabulary and ownership.

## 21. Migration Principles

1. Preserve academy data and its behavior. Do not rename or repurpose legacy classes as part of LTS work.
2. Build LTS records additively. Identify source IDs and store explicit crosswalks where migration is approved; never assume IDs or names are globally equivalent.
3. Profile and report duplicates, missing relations, orphan records, free-text opponents, identity conflicts and invalid category/club mappings before import. Route unresolved rows to manual review; do not guess.
4. Keep tenant boundaries and authorization intact. Optional links require verified identity and tenant-safe access policies.
5. Use staged, repeatable migrations/backfills with backups, dry-run reports, idempotency, reconciliation totals and rollback strategy. No dual-write unless a documented transition contract requires it.
6. Preserve history and audit: Player transfers close/open membership intervals; score corrections record actor/reason; media/content migration retains source attribution and legacy slug redirects.
7. Rebuild derived standings/statistics from canonical Match/MatchEvent inputs and compare totals. Do not migrate projections as authoritative truth.
8. Resolve public route/slug collisions before redirecting `/berita`, `/news`, or `/ssb`; preserve stable aliases where search and user links require them.
9. Provider-region adoption/backfill must retain source codes and handle changed/retired geography through an explicit versioned review.
10. Every future migration plan names its owner context, data source, transformation, validation, rollback and user-visible compatibility behavior.

## 22. Future Task Dependency Map

| Task | Deliverable | Must follow / depends on |
|---|---|---|
| 03 Dashboard LTS | LTS overview shell/dashboard | This IA, SSB dashboard design baseline, LTS permission boundary. Do not invent unavailable metrics. |
| 04 User, Role & Permission | LTS access model | Platform context; keep academy Tenant users and platform operators’ scope explicit. |
| 05 Region, Zone & Address | Region adapter, addresses, LTS grouping | Provider evaluation, code-based hierarchy, separate LTS Region/Zone mapping. |
| 06 CMS Core | CMS entities/workflows/media | Naming, CMS context, existing media/storage assessment, access/publishing rules. |
| 07 Public CMS | Dynamic public home/news/pages | Task 06, route/slug collision plan, public design baseline, media/SEO decisions. |
| 08 Competition Core | Club, Player, Competition, Category, Venue foundations | Tasks 04–05; Club/Player independence and optional verified academy links. |
| 09 Competition Entry / Registration | Entry lifecycle and multiple entries per Club | Task 08; one Entry truth, category consistency, display name. |
| 10 Roster & Verification | Player documents, review and competition rosters | Tasks 08–09; identity resolution and eligibility rules. |
| 11 Groups & Knockout | Format, Group, Round, bracket configuration | Tasks 08–09 and match scheduling constraints. |
| 12 Match Core | Canonical scheduled match/result state | Entries, Category, Venue, competition lifecycle; use structured participants. |
| 13 Match Events | Event capture | Task 12 and roster/player attribution; event does not own official score. |
| 14 Result Engine | Score/result correction and eligibility rules | Tasks 12–13; Match is official result authority. |
| 15 Standings & Head-to-Head | Derived tables and tie-break rules | Task 14 and Competition rule ownership; rebuildability. |
| 16 Statistics | Scorer, card, discipline and other projections | Tasks 13–15; explicit event/stat qualification rules. |
| 17 Public Competition Experience | Competition, Match, table, roster pages | Tasks 07–16; public read projections and no fabricated records. |
| 18 Match Monitor | Dense live operations UI | Tasks 12–14; shared LTS design system and auditable updates. |
| 19 Competition Finance + Notification | Competition-specific financial/notification workflows | Entry lifecycle and Task 04; define provider boundary, do not reuse academy tuition/BTN silently. |
| 20 Friendly Match + Player Transfer | Friendly workflow and transfer history | Tasks 08, 12–14 and membership model; friendly defaults to Competition type, transfer preserves intervals. |
| 21 Final Audit & Release | Cross-context, migration, accessibility/security and release audit | All prior tasks; verify data, access, routes, derivations, package state and operational readiness. |

## 23. Explicit Non-Goals

Task 02 is architecture documentation only. It does not create migrations, alter schema/models/controllers/routes/Filament resources/Blade/CSS/Tailwind, install Composer or npm packages, seed or migrate data, rename/delete/refactor legacy code, deploy, commit, or push. The names and relationships above are decisions for future work, not claims of current implementation.

## 24. Inputs for Task 03

Task 03 should build the LTS dashboard within the existing LTS product shell, using the Tenant/SSB panel as the strongest visual/interaction baseline from Task 01. Keep Platform operator scope distinct from LTS module permissions while sharing the product’s tokens and component language. Use the primary navigation in §14 and Overview as the landing page. Show only metrics and queues backed by real LTS records and authorized queries; until those modules exist, provide truthful empty/setup states rather than academy data or invented competition metrics. Keep the dashboard ready to link into Competitions, Clubs & Players, CMS, Venues/Regions, and later Competition Finance without creating a separate visual system.

## Architecture Correction — Separate Jubelse Platform and LTS Control Planes

**Correction date:** 26 October 2026. This addendum records the product-boundary correction after Task 03; it does not erase the historical wording above or revise unrelated Task 02 domain decisions.

- `/platform` is the **Jubelse Platform** panel for SaaS/control-plane operations such as tenant/platform administration, subscriptions, billing, provider controls and deployment settings. Platform no longer owns the LTS module shell.
- `/lts` is the **Liga Top Skor** panel and owns LTS operational modules, its own authentication realm, and its own future Users & Access module.
- `/app` remains the **Tenant / SSB** panel for academy operations.
- The authentication identities are independent: `PlatformUser` in `platform_users`, `LtsUser` in `lts_users`, and Tenant `User` in `users`. Task 03B establishes only the LTS authentication foundation; matching email addresses do not link accounts. There is no implicit login, role sharing, SSO or privilege crossing.
- Platform authorization remains independent. Future LTS authorization uses LTS-owned `lts_roles`, `lts_permissions`, `lts_user_roles`, and `lts_role_permissions`. Tenant authorization remains in the existing `roles`, `permissions`, `user_roles`, and `role_permissions` tables.
- LTS owns its global dashboard, LTS Users & Access, LTS modules and visual identity. Platform control-plane pages remain separate. `/app` keeps its Tenant/SSB identity and behavior.
- The optional verified `Tenant`–`Club` link decision in §2 and §6 is unchanged. All other valid Task 02 domain ownership, relationship, naming, migration and dependency decisions remain in force.

Task 03 remains the historical record of the `/platform`-based LTS shell. Task 03B documents its correction and migration to `/lts` in `docs/implementation/TASK-03B-LTS-PANEL-SEPARATION.md`.
