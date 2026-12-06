---
title: 'Parish metric books and acts'
type: feature
ticket: 1
created: '2026-12-03'
status: done
baseline_revision: '0d63c70976a118fe4ff85263691e76bcdd85fceb'
route: full
route_source: auto
risk: high
review: thorough
review_source: auto
lenses_ran: [blind-hunter, edge-case-hunter, verification-gap, intent-alignment]
review_loop_iteration: 0
context:
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/tickets/story-карыстальніца-вядзе-метрычныя-кнігі-і-акты-парафіі.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/arch-epic-parish-archive/a1-technical-contract.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/e02-preparation-and-handoffs.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/ux-epic-archive-navigation/EXPERIENCE.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/ux-epic-archive-navigation/mockups/archive-compact.html
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/ux-epic-archive-navigation/archive-compact-preview.html
---

> Актуальнасць 2026-12-06: гэты дакумент захоўвае гістарычныя намеры і сведчанні свайго этапу, а не новыя патрабаванні да бягучай рэалізацыі. Патрабаванні snapshots, токенаў версій, гісторыі праўкаў, асобнай выпіскі, нумара рэвізіі і singular confession замененыя [планам бягучага стану і цэласнасці](../../../plan-e02-current-state-and-integrity.md) і A1 рэдакцыі 3. Цяпер ёсць толькі актуальны стан; `historical_number` — nullable неўнікальны нумар метрычнага акта, `household_number` — нумар двара, `confessions` — адзіны спіс канфесій. Ранейшыя вынікі праверак не пацвярджаюць новыя змены.



<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** The authenticated project has no parish archive. Researchers need to retain complete historical acts and their originals while correcting research metadata.

**Approach:** Implement story 2.1, Requirements 1–17, through the accepted A1 contract: parishes, unique annual books, three metric act types, text variants, citations, revision history and confirmed removal.

## Boundaries & Constraints

**Always:** Preserve E01 auth/verified/CSRF boundaries. Preserve Unicode text and nonblank citation exactly. Commit record state and immutable snapshots together; require expected versions for record/book changes. Include all six A1 tables needed for foreign keys. One account/project; Belarusian archive UI; reuse existing components.

**Never:** Implement story 2.2 settlement/revision UI, AI, queues, parsing, imports, archive catalogues, trash/restore, new dependencies or commits. Do not edit tickets or duplicate architecture documents.

## I/O & Edge-Case Matrix

Every row is Given / When / Then acceptance, including failure behavior; numbers refer to story requirements.

| Given | When | Then |
|---|---|---|
| Parish dictionary (1) | Create same-name entries, edit optional names/confession/note, delete | Distinct IDs persist; blank primary name fails; referenced parish cannot be deleted |
| Existing annual book (2–3) | Create/edit or browse years/types/pages | Required parish/year, unique pair including races, existing-book link; stable pagination and correct parent |
| One complete act (4–7) | Save any variant, paragraphs, citation, partial dates | One record; exact text; unknown values remain unknown; invalid known date components and missing required data fail visibly |
| Saved variants/citation (5–6) | Add, edit or clear a value | Same ID; first and subsequent values retained in history; at least one nonblank variant remains; neighbours unchanged |
| Matching active text (8) | Save another record | Exact cross-variant/project warning and existing-record link; explicit override still validates; self/history/deleted excluded |
| Fresh edit or injected failure (9–10) | Submit stale form or fail before snapshot | No lost update or partial commit; input retained; readable current state; network uncertainty asks to reread before retry |
| Active or deleted act (11–12) | Cancel/omit/confirm deletion, repeat or submit stale commands | Only confirmed current command removes; snapshot retained; stale/repeated commands cannot resurrect or add revisions; failure rolls back |
| Guest/unverified/logged-out or wrong book (13) | Read/mutate/history/duplicate request | No disclosure or mutation; server checks parent; public props/errors contain no archive text |
| Active and removed records (14) | Read internal processing input | One consistent current snapshot including identity/version/grouping/dates/text/citation; removed record absent; no processing starts |
| Wrong book/type or populated book (16–17) | Move act/change type or book parish/year | ID/history survive; old/new lists agree; book impact warning precedes save; no invented dates, uniqueness/stale/failure bypass |
| Three act types, multiple years/parishes (15) | Complete archive journey and negative scenarios | Evidence accounts for successful saves, warnings, failures, removals and active totals using explicitly test metadata |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `bootstrap/app.php`: protected group and normalization exclusions; shared props in `app/Http/Middleware/HandleInertiaRequests.php` stay archive-free.
- `app/Models/User.php`, `app/Http/Controllers/Settings/ProfileController.php`, `app/Http/Requests/Settings/ProfileUpdateRequest.php`: model attributes, typed requests/responses and flash conventions. No archive models exist.
- `resources/js/app.ts`: automatic AppLayout; `resources/js/components/AppSidebar.vue`: navigation entry. Reuse Heading/InputError and existing button/input/label/dialog/alert/select components.
- `resources/js/pages/settings/Profile.vue`: form and Wayfinder conventions; `vite.config.ts`: generated route functions.
- `tests/Pest.php`, `tests/Feature/DashboardTest.php`, `tests/Feature/Auth/`: RefreshDatabase, verified/unverified factories and E01 regression coverage.
- `compose.yaml`, `phpunit.xml`: Sail PostgreSQL 18, isolated `testing` database. Containers currently stopped. Installed Laravel 13.33, Inertia 3.3, Wayfinder 0.1, Pest 4.7; host PHP 8.3.

## Tasks & Acceptance

**Execution:** Tasks widen one end-to-end feature; the matrix supplies their Given/When/Then acceptance criteria.

- [x] `database/migrations/*_create_parish_archive_tables.php`, `app/Models/{Parish,Settlement,MetricBook,RevisionMaterial,ArchiveRecord,ArchiveRecordRevision}.php`, `database/factories/`, `database/seeders/`: implement A1 schema, CHECK/FK/unique constraints and useful test factories/seeders; no historical sample attribution in production seeds.
- [x] `app/Enums/{RecordKind,DateEvent}.php`, `app/Actions/{SaveArchiveRecord,DeleteArchiveRecord}.php`, `app/Http/Requests/{SaveParishRequest,SaveMetricBookRequest,SaveArchiveRecordRequest,DeleteArchiveRecordRequest}.php`, `bootstrap/app.php`: validated metric input and transactional version/snapshot operations; preserve original strings.
- [x] `app/Http/Controllers/{ParishController,MetricBookController,ArchiveRecordController}.php`, `routes/web.php`: first working parish/book/act create-open flow, then edit/history, duplicate confirmation, scoped deletion and paginated browsing; safe failures and book conflict handling.
- [x] `app/Actions/ReadArchiveRecordInput.php`: single joined consistent active-record read exposing the A1 internal input contract.
- [x] `resources/js/pages/archive/{Parishes,Parish,Book,Record,History}.vue`, `resources/js/components/archive/{ParishForm,BookForm,RecordForm}.vue`, `resources/js/types/archive.ts`, `resources/js/components/AppSidebar.vue`: accessible forms/navigation, variants/dates, impact/deletion/duplicate confirmation, visible errors, preserved input and uncertain-network handling; Wayfinder links.
- [x] `tests/Feature/{ParishArchiveTest,MetricBookTest,ArchiveRecordTest,ArchiveAccessTest,ArchiveRecordInputTest}.php`: cover every matrix row, including real PostgreSQL constraints/race outcomes, injected snapshot failures, stale edits/deletes, parent mismatch and public leakage.
- [x] Run affected tests/checks; inspect the browser journey and network-failure handling. Record results here against Requirements 1–17, with counts and any limitations.
- [x] Obtain independent review of access and history/deletion boundaries; resolve reachable defects before acceptance.

## Implementation Notes

- Implemented the six A1 tables with PostgreSQL parent/kind checks, restricted foreign keys, book uniqueness, stable pagination indexes and immutable revision models. One optional local/testing-only seeder uses explicitly synthetic metadata; default/production seeding is unchanged.
- Protected controllers and typed requests expose parish/book/metric-act browsing and mutations. Record edits/removal lock the active row, require its expected version, and commit a complete snapshot in the same transaction. Book changes enforce expected versions, impact confirmation and authoritative uniqueness after validation.
- Original text variants and nonblank citation bypass trimming; partial dates preserve unknown components. Duplicate checks compare current active strings across variants. Internal processing input uses one joined query and starts no work.
- Added Belarusian Vue pages/forms, generated Wayfinder navigation, history, explicit removal/impact/duplicate confirmations, preserved drafts and uncertain-network reread instructions.
- Necessary verification repairs: the pre-existing empty `UserFactory::withTwoFactor()` now returns encrypted test state (2FA remains disabled); Vite formatter explicitly ignores `_bmad/**`, `_bmad-output/**` and `skills-lock.json`, keeping workflow artifacts outside app formatting without rewriting them.

## Plan Change Log

## Review Triage Log

Review pass 1: four lenses; 4 medium observations (two share one recovery-link root cause), 7 false/non-defect observations. Three bounded patches; no intent or architecture change.

| Lens / observation | Verdict | Route and evidence |
|---|---|---|
| blind-hunter: lost-response recovery after book move/create | medium | patch: RecordForm submits selected book but recovery uses old props; offer submitted target and original locations. |
| edge-case-hunter: simultaneous identical uncommitted creates | false | Reject: story 8 starts with an existing active record. Neither concurrent uncommitted create satisfies that precondition; exact duplicates are advisory, not a uniqueness guarantee. Authoritative committed-existing check remains in the save transaction. |
| edge-case-hunter: recovery uses obsolete book | medium | patch: same verified root cause as blind-hunter; one shared correction. |
| verification-gap: history response originals unasserted | medium | patch: add exact returned snapshot values to existing history test; database-only assertions do not protect serialization. |
| verification-gap: overlapping book updates untested | medium | patch: add coordinated application-update regression; production row lock already implements required serialization. |
| intent: browser workflow versus HTTP tests | false | No code deviation: real Chrome acceptance exercised UI and network states; no browser-test dependency is requested. |
| intent: historical book parish/year reconstruction | false | A1 snapshots explicitly retain grouping IDs; previous book metadata snapshots are not required. Current grouping derives through the book. |
| intent: database-level revision immutability | false | No public revision mutation route; model guards and transactional actions enforce application writes. A1 does not require database triggers/permissions. |
| intent: semantic completeness of entered historical act | false | User chooses one complete act; automatic parsing/semantic determination is explicitly excluded. |
| intent: original story absent from diff | false | Existing story/A1 are unchanged authoritative files, loaded before implementation; absence from diff is expected and no deviation is identified. |
| intent: factory/formatter ancillary changes | false | Narrow baseline verification repairs; no archive behavior defect identified. |


## Design Notes

Full route: high-impact private data and original/history preservation justify durable handoff. Consolidate only actual shared record mutation/snapshot logic for story 2.2. Current state lives in records; revisions are immutable evidence. Database uniqueness remains authoritative after request validation. Duplicate comparison uses exact strings without normalization. Use safe handled failures and client uncertainty states, never success before commit. Generate Laravel files with Artisan; activate relevant backend/frontend/testing skills before edits.

## Verification

Start existing services with `docker compose up -d`. Commands below run via `docker compose exec laravel.test`:

- `php artisan test --compact tests/Feature/ParishArchiveTest.php tests/Feature/MetricBookTest.php tests/Feature/ArchiveRecordTest.php tests/Feature/ArchiveAccessTest.php tests/Feature/ArchiveRecordInputTest.php`
- `php artisan test --compact tests/Feature/DashboardTest.php tests/Feature/Auth`
- `vendor/bin/pint --dirty --format agent`
- `composer types:check`
- `npm run check` and `npm run types:check`
- `npm run build`

All must pass. Run `git diff --check`; inspect `php artisan route:list --path=archive -v`. Ask the user to run the complete `php artisan test --compact` suite after affected tests pass. Browser checks cover cancelled confirmation, entered-text retention and unknown network result; record actual evidence without claiming unexecuted checks.


### Executed verification evidence (2026-12-03)

- PostgreSQL archive feature suite: **59 passed, 600 assertions**. The uniqueness race uses two real PostgreSQL connections: a blocked competing insert loses with SQLSTATE `23505` after the winner commits. Injected failures prove rollback for record create/edit/move/delete and book grouping/version updates.
- E01 regression: **27 passed, 1 skipped, 88 assertions** (`DashboardTest` and `Auth`; the skipped test requires the intentionally disabled 2FA feature).
- `composer types:check`, `vendor/bin/pint --dirty --format agent`, full `npm run check`, `npm run types:check`, `npm run build`, `git diff --check`: passed. `route:list --path=archive -v` shows all 13 routes behind `web`, `auth`, `verified`.
- The first full frontend check exposed only formatting of workflow artifacts; the explicit formatter scope above resolved it. Host Node 18 cannot execute the installed frontend toolchain; frontend checks use the existing Sail Node 24 runtime.

| Requirements | Automated evidence |
|---|---|
| 1–3 | Same-name parishes, optional metadata, referenced dictionary restrictions (including settlements and retained soft-deleted ancestry); distinct/duplicate annual books, occupied-pair edits, PostgreSQL insert race, year ordering and stable filtered pagination. |
| 4–7 | All three metric kinds and all initial text variants; exact Unicode/paragraphs/edge whitespace, later variant originals and corrections, citation changes/clearing/neighbor isolation, unknown/partial dates and impossible known components. |
| 8–10 | Cross-parish/cross-variant duplicate link and override; self/history/deleted exclusions; required fields still enforced; stale edit draft retention, atomic snapshot failure rollback. |
| 11–14 | Missing/cancelled/stale/repeated/confirmed removal; retained originals and snapshots, active counts, unavailable deleted URLs/history/input, parent mismatch, all 13 guest/unverified surfaces, logout/public props/errors, one-query current internal input and no queued processing. |
| 15 | Synthetic integrated journey: four successful creations (including explicit duplicate override), one edit, a rejected save, cancelled/rejected removal and one confirmed removal; **3 active records, 4 retained records, 6 snapshots**. |
| 16–17 | Same-ID move/type correction retains dates/citation/history and updates both lists; invalid grouping/type/version rejected; populated-book impact confirmation, uniqueness/stale guards and injected rollback. |

Final integrated rerun by the implementing agent: **86 passed, 1 intentionally skipped, 688 assertions** (archive plus Dashboard/Auth), 4.48 seconds.

### Real-browser acceptance evidence

A real isolated Chrome CDP session exercised the built application against PostgreSQL `testing`, with temporary PHP router/server and fixture account under `/tmp`; production data and `.env` were untouched.

- Login → archive → new parish → annual book → complete act preserved edge whitespace, paragraphs and partial dates. Repeated saves reached version 4; history showed all four snapshots and the exact first text.
- Cancelling deletion left version 3 unchanged. Blank-text validation retained the unsaved citation. A forced offline submission showed the explicit uncertain-result warning, retained the draft and blocked retry. Actual reread in a second tab confirmed the saved state without replacing the original draft; acknowledgement and a recovery save succeeded.
- Changing a populated book from 1815 to 1816 required confirmation. Cross-parish/cross-variant exact duplicate warning, existing-record link and explicit override worked. Both browser-created records were then confirmed removed; their ordinary/history URLs returned 404.
- All three metric-type filters in the fixture book each returned one record. Browser accounting before the final test reset: **2 parishes, 2 books, 3 active fixture records, 2 removed browser records, 10 snapshots**. The second book's active count changed 2 → 1 → 0 across confirmed removals.
- Screenshots were inspected, including `/tmp/archive-network-uncertain.png`, `/tmp/archive-history-version4.png`, `/tmp/archive-book-impact.png` and `/tmp/archive-confirmed-removal-empty-book.png`. Chrome and temporary PHP server stopped; no temporary watcher remains. The final automated rerun reset the isolated browser fixtures.

Independent access/history/deletion review completed through all four lenses. Three bounded corrections resolved; nothing deferred. No commits created, following the approved constraint.


### Final review corrections and parent verification

- Recovery freezes the submitted original/target book IDs: uncertain moves offer both record locations, and uncertain creates offer the submitted target book. Chrome intercepted responses after committed PATCH/POST: original URL 404 versus target version 2, and newly created record visible in target book; changing the selector did not alter recovery links or discard draft.
- History response now asserts exact versions, original/corrected text and citations. Two coordinated HTTP workers prove overlapping book edits result in one redirect and one stale-version rejection, retaining the winner at version 2.
- Parent reran every Verification command after these corrections: **87 passed, 1 intentional skip, 720 assertions**; Pint, PHPStan, full frontend formatting/lint, Vue types, production build and diff whitespace check all passed. Archive subset: 60 tests, 632 assertions; E01: 27 tests, 88 assertions.
- Matrix audit: all eleven rows have executed passing regression coverage in the five archive test files; real-browser evidence additionally covers cancellation, draft retention and uncertain network outcomes. No disabled archive tests.


## UX refinement — authorized 2026-12-03

The user explicitly authorizes autonomous continuation of this existing uncommitted implementation, without questions or commits, updating this plan only. Preserve the frozen original requirements, A1 and risk high. This is a new implementation pass after the earlier built result, not a request only for another review. The user’s detailed UX request and EXPERIENCE.md authorize the navigation/visual changes below; no product or A1 change is authorized. Do not start story 2.2. No new planning documents or dependencies. Keep existing uncommitted work, including unrelated changes.

### Additional governing context

- `../ux-epic-archive-navigation/EXPERIENCE.md`
- `../ux-epic-archive-navigation/mockups/archive-compact.html`
- `../ux-epic-archive-navigation/archive-compact-preview.html`

### Implementation tasks and acceptance

- [x] Replace the starter shell only for archive pages with a Belarusian warm beige/cream/wine archive layout, compact current-parish navigation and breadcrumbs. Responsive collapsed mobile navigation, visible keyboard focus, no Dashboard/Repository/Documentation, no opened-now block, no generic history controls, no active revision/settlement UI. Parent links: record → book → book list → parish → directory.
- [x] Split parish overview from its complete book list. Add authenticated server-side directory search across primary/alternative names and useful disambiguators, and year search over all books in the current parish. Both lists paginate (12 per page), order stably and retain query/page when returning via parent navigation; new search resets page. No full catalogue or book collection loaded simply for navigation/pagination; form choices may be loaded separately on demand, avoiding hidden full collections on reading pages.
- [x] Open existing full parish/book/record forms by explicit actions (accessible modal or dedicated edit area); record initial screen is readable text and metadata with all variants, dates, citation/note, history and delete still available. Keep all existing error/duplicate/version/impact/delete and network-uncertainty behavior, exact strings and recovery links. Closing/reopening forms must not silently erase an unsaved draft; block accidental closing while mutations are processing.
- [x] Add meaningful endpoint regression coverage for whole-dataset primary/alternative parish search, book-year search, stable pagination of 60 annual books, correct parent isolation and protected new routes. Preserve old behavior tests while adjusting only changed response locations, not reducing original requirements. Expand the opt-in local/testing ParishArchiveSeeder to at least 13 explicitly synthetic parishes (including same-name distinguishable entries), 60 books in one parish and three act kinds; production seeding remains untouched.
- [x] Run affected tests, E01 regressions, Pint, PHPStan, frontend check/types/build, diff check and route middleware inspection using existing Sail runtime. The parent agent additionally inspects real Chrome against isolated testing data at the required scale; no claim that automated success proves UX convenience.

### Code map for this pass

`resources/js/app.ts` chooses the automatic layout; add an archive-specific layout there without altering auth/settings/dashboard. `resources/js/pages/archive/{Parishes,Parish,Book,Record,History}.vue` currently use AppLayout, persist forms in content, and expose IDs as historical numbers; replace that presentation and add the parish book-list page. Reuse `components/archive/*Form.vue`, UI Dialog primitives and existing navigation route functions. Keep forms' complete field sets and recovery behavior. `ParishController` currently returns books on show; separate overview/count from a new book-list GET. `MetricBookController::show` and `ArchiveRecordController` currently eagerly load all selection options; defer those to explicit form-opening visits or bounded selectors while preserving move/edit functionality. All new GET routes remain within the existing web/auth/verified group. Do not change record mutation actions/schema/A1. `tests/Feature/{ParishArchiveTest,MetricBookTest,ArchiveAccessTest}.php` hold list/security expectations. `.ai/rules` does not exist in this checkout. Sail PostgreSQL and Node 24 are the established test runtime.

### Acceptance scenarios for UX pass

Given 13 synthetic parishes and 60 books, when searching/paginating every page and switching parish, then only correct full-dataset matches appear, each book occurs once, sidebar stays short and parent links retain the originating list query/page. Given an act, when reading then explicitly editing, then all original fields and guarantees remain available and no historical number is invented from the ID. Given a failed save/network response, then the draft and actionable recovery remain visible. Given widths 320–1024, then navigation collapses and content/forms have no horizontal overflow. Given guest or unverified access to new routes, then archive content is unavailable.

### Current-pass evidence

Completed implementation and verification; ready for human UX acceptance, not accepted. Original verification above describes the previous implementation only. The root agent saved the complete pre-pass working files under `/tmp/dreva-e02-ux-baseline` for a clean comparison with this UX pass; git baseline remains unchanged. No commits and no story acceptance.


### UX pass implementation and executed checks

- Implemented dedicated `ArchiveLayout`, `ArchiveHeading`, retained `EditPanel`, parish overview and `archive/Books`, and Wayfinder parent links. Warm beige/cream/wine applies only to archive pages; auth/settings stay under existing layouts. No story-2 interactive controls. Search is server-side, 12 entries/page, stable ordering; parish primary/alternative names, confession/note and parish-scoped year search are covered. Parent navigation retains list query/page/type during client navigation.
- Form choices load only on explicit form actions. Cached successful choices keep forms mounted across validation redirects; failed choice loads and searches have visible retry messages. Reading pages do not load full catalogues. All original fields, history, confirmation, duplicate detection and recovery links remain. New-act type is explicitly selected, and unknown historical numbers no longer display technical IDs.
- Full final PostgreSQL suite (`php artisan test --compact --no-ansi` via Sail): **101 passed, 4 skipped, 1044 assertions**. Four skips are existing Auth/Settings tests for intentionally disabled 2FA; no archive test is skipped. The narrower archive+E01 pass before the final additional test was 91 passed, 1 skipped, 994 assertions. The added exclusively-soft-deleted-book regression passes with 19 assertions, including UI counts, rejection and confirmed grouping change.
- Final `vendor/bin/pint --dirty --format agent`, `composer types:check`, `npm run check`, `npm run types:check`, `npm run build`, `git diff --check`: passed. `npm run check`: 73 formatted files, 66 linted files, no warnings/errors. Build has only the existing optional-fontaine advisory; no dependencies were added. All 14 archive routes show `web`, `auth`, `verified`.
- Matrix audit: original eleven behavior rows remain covered by the five archive feature files and passed in the full suite. Additional tests cover complete-dataset directory searches, disambiguation/validation, all 60 annual books once each over five pages, parish isolation, optional form choices and new route access.

### Actual Chrome UX evidence

A real isolated Chrome CDP session used the actual built Vue/Laravel application, real login/CSRF and PostgreSQL database `dreva_ux_e02_20261203`. Default DB, `.env`, source requirements and A1 were untouched. Browser server was temporary, not a deployment. Initial fixtures were **13 clearly synthetic parishes, 60 books (1840–1899) in one parish, 3 active acts of the three kinds**.

- Opened both directory pages, searched an alternative name from outside the first page, distinguished same-name parishes by confession/note, tested no-result search and empty second-parish books. Visited all five book-list pages: exactly 60 distinct book links. A new search resets page; record → filtered book → searched/paginated book list → parish → searched directory preserves the originating client-navigation state. Sidebar stays short; no infinite tree, opened-now block or generic history controls.
- Verified reading initially has no edit form. Created an act with exact edge spaces, Unicode and paragraphs, a month-only date and exact citation; closed/reopened its draft, forced blank-text rejection and verified citation/date/draft retention after the full server redirect. Successfully added translation, opened versions 1/2, cancelled deletion, then confirmed it. Required type starts blank. Historical number remains unknown rather than being replaced by ID.
- Forced real offline record submission: visible uncertain state, retained draft, disabled retry, recovery and subsequent successful save. Separately intercepted a PATCH response after its commit: saved version 2 was reread, the original form's stale retry was rejected with draft retained, and manually transferring the intended correction into the current form saved version 3. Old versions are deliberately never silently advanced.
- Forced offline directory search and optional form-choice load; previous results/query remained and explicit retries succeeded. Tried an occupied book year: existing-book link and entered year remained visible after rejection.
- Created another synthetic parish with two alternative names/languages, confession/note, edited it and exercised both native cancelled and confirmed unused-parish deletion. Created an additional parish/book, confirmed a cross-parish/cross-variant exact duplicate, moved that same act to another book/type with another explicit duplicate confirmation, checked history and confirmed removal. Empty-book year edit succeeded.
- Checked 320/375/560/768/1024 widths, including open forms and mobile navigation. Screenshot inspection caught clipped mobile deletion controls even though document scroll-width assertions passed; the fix was visually rechecked and each dialog descendant now fits the 320px viewport. Strong destructive contrast is retained under the global dark preference. Keyboard Enter opens mobile navigation; Tab stays inside confirmation; Escape cancels and returns focus to its trigger.
- Final isolated fixture accounting: **14 parishes, 61 books, 3 active acts, 2 removed acts, 12 snapshots**. The browser-created temporary unused parish was removed; the extra parish/book remain explicitly synthetic. Three active original fixture acts remain; one received two note revisions during lost-response recovery. The 60-book parish still has exactly 60 books.
- Inspected screenshots under `/tmp`: `dreva-e02-books-final.png`, `dreva-e02-created-reading.png`, `dreva-e02-history.png`, `dreva-e02-network-uncertain.png`, `dreva-e02-mobile-form.png`, `dreva-e02-mobile-delete-fixed.png`. Temporary CDP scripts are also under `/tmp`, not repository tests or new dependencies. Boost browser logs had only old entries; those were ignored. This is executed interaction/visual evidence, **not human acceptance of UX convenience**.

### Review triage for this UX pass

Four independent inspection lenses ran (`blind-hunter`, `edge-case-hunter`, `verification-gap`, `intent-alignment`) against the implementation diff; the UX-only diff additionally distinguished preserved earlier work. No unrelated prior changes were reverted.

| Finding | Verdict and resolution |
|---|---|
| blind-hunter | No concrete reachable defect found; access/parent/version/history/deletion boundaries inspected. |
| edge: concurrent identical uncommitted creates | false, carried from original triage: requirement 8 begins with an existing active record, duplicates are advisory rather than unique. Neither uncommitted create satisfies that precondition; no locking protocol added. |
| edge: lost committed record response retains old version | low clarity issue, patched: stale rejection is required rather than automatically overwriting newer state; instructions now tell users to transfer desired edits to the current form. Chrome proved commit/drop → reread → retained stale rejection → current-form successful correction. |
| edge: lost committed book response retains old version | low clarity issue, patched in BookForm: same explicit current-form recovery instructions, existing optimistic-lock guard preserved. No claim of automatic draft merging. |
| verification-gap: only-deleted-record book impact not covered | medium verification gap, patched with a 19-assertion HTTP regression for refusal and confirmed update; production `withTrashed()` behavior already correct. |
| intent: UI journeys/keyboard/network/scale not proved by HTTP diff | false as a remaining gap: actual Chrome evidence is recorded above separately from automated tests. |
| intent: bounded recent links absent | false as a required feature in the explicit user decisions; omitted optional recent lists to keep navigation minimal. No persistent recent research content stored. |
| intent: history parent link not visibly a button | low, patched with archive button styling while keeping one parent control. |
| intent: full choices loaded when opening a form | false as catalogue-pagination violation: lists/read screens paginate on server and omit choices; explicit form selection preserves prior move/edit capabilities. Native selection was exercised with 61 books. Selection at thousands of choices is not claimed as tested. |
| intent: earlier backend coverage versus current UX coverage | false as a scope defect: earlier A1 behavior remains covered and current UX-specific browser evidence is separate. |
| intent: plan/status/commits outside code diff | false as a code finding; recorded here: no commit, no acceptance, existing plan updated. |
| parent visual inspection: mobile confirmation clips while page width passes | medium, patched dialog child constraints and button wrapping/contrast; screenshot and descendant bounds rechecked at 320px. |

No unresolved implementation findings or deferred work. No requirement or A1 change was needed. Mutation actions, migration, bootstrap changes, UserFactory, AppSidebar and Vite configuration match the pre-pass snapshot byte-for-byte; only relevant UX/search/test/seeder files changed in this pass.

### Assumptions and limits

- Separate collapsible retained edit panels satisfy explicit form actions; exact modal/pixel fidelity is not required by the accepted visual direction. Optional recent-link sections were omitted. Client-navigation query/page retention is in memory; persistence across a full reload or browser closure is not promised.
- The explicitly authorized synthetic browser data lives in an isolated database, not the default empty connection reported by Boost. Nothing was migrated or seeded into that default database.
- Only human UX acceptance remains. Story 2.2, requirements, A1 and ticket files were not edited; no commits/push/publication/deployment occurred. Plan `built` means implemented and checked, not accepted.

### Short manual UX acceptance route

The isolated fixture DB and local-only fixture account remain for reproduction. Temporary Chrome and PHP server were stopped after verification. Start the existing Sail services if necessary, then run:

```bash
docker compose exec -T -e APP_ENV=testing -e DB_DATABASE=dreva_ux_e02_20261203 -e SESSION_COOKIE=dreva_e02_ux_session -e SESSION_DRIVER=database -e CACHE_STORE=array -e MAIL_MAILER=array laravel.test php artisan serve --host=0.0.0.0 --port=8093 --no-reload
```

Get the app container's current IP with `docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' dreva-laravel.test-1` and open port 8093, path `/archive/parishes`. During this check the IP was `172.33.13.3`; it can change when containers are recreated. Login: `ux-e02@example.test`, password `Test-only-e02-browser` (synthetic isolated account only). No `.env` change is needed. Stop this temporary server with Ctrl+C afterward.

1. Search `аднайменная` and `Synthetic parish 9`; compare the distinguishing metadata, then open `ТЭСТ: даследчая парафія`.
2. Open its 60 books, go to page 5 and open a book. Use the parent button; page 5 should remain. Search `1843`, open that book and switch the three act filters.
3. Open an act: assess reading comfort, citation/date presentation and discoverability of edit/history. Open/close edit, retain a draft, add a text variant and inspect history.
4. Exercise cancelled deletion first, then confirmed deletion only on a newly created synthetic act. Verify record → book → book list → parish and the mobile navigation at 320–375px. Decide whether the result is convenient enough to accept; automated checks do not decide that.
