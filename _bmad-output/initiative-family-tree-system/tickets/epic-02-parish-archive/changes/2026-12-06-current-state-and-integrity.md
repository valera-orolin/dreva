---
title: E02 current state and archive integrity
type: refactor
ticket: ''
created: '2026-12-06'
status: built
baseline_revision: 0d63c70976a118fe4ff85263691e76bcdd85fceb
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

Simplify E02 to current domain state without versions or edit history. Remove the remaining book/material concurrency counters and duplicated parish confession column, preserve current data and grouping rules, repair archive input integrity and restore the optional historical metric act number. Update E02 documentation to the resulting implementation.

Success: existing current content and relationships survive upgrade; both archive flows support their agreed create/read/edit/delete operations without version tokens; valid partial dates and historical numbers persist and invalid writes fail atomically.

## Boundaries & Constraints

**Always:** Preserve pre-existing workspace changes, IDs, current texts, dates, citations, grouping, soft deletion, transactions, error handling, authenticated access, created_at and updated_at. Retain revision-material uniqueness for one known year and one unknown year per settlement. Preserve household numbers and existing structured confessions. Merge legacy confession data without information loss or duplicate entries.

**Never:** Introduce replacement versioning, new confession/history tables, dependencies, speculative architecture, AI/normalization/graph storage, future epic design, commits or unrelated functional changes. Do not invent lost historical numbers; newly restored values are nullable.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Repeated edit | Book/material edited twice without version token | Latest successful state persists | Existing unique/FK/impact checks still apply |
| Upgrade | Current rows with versions and either/both confession fields | Current content retained; legacy confession merged once; removed columns absent | Malformed data stops migration transaction without deletion |
| Legacy confession | Known alias, unknown spelling, duplicate denomination | Canonicalize known alias, preserve unknown text, avoid duplicate entry | Existing unknown values remain visible and preservable in edits |
| Metric number | Create, edit, duplicate value, clear, omitted on move | Nullable non-unique historical_number; omitted value preserved | Invalid value rejected without partial save |
| JSON input | HTTP or direct action; invalid shape/event/date | Reject invalid structures and impossible dates | Validation failure preserves prior state |
| Partial date | Unknown year/month/day or all unknown | Null components remain null; wholly unknown date becomes empty list | No inferred historical date |

</frozen-after-approval>

## Code Map

- `database/migrations/2026_12_03_071534_create_parish_archive_tables.php` creates legacy columns and year/version checks; no record snapshots remain. Already applied locally: use a forward migration.
- `app/Http/Controllers/{MetricBook,RevisionMaterial}Controller.php`, corresponding Save requests, models, factories and `resources/js/components/archive/{Book,RevisionMaterial}Form.vue` contain remaining domain version protocol.
- `app/Models/Parish.php`, `SaveParishRequest.php`, `ParishController.php`, `app/Enums/Confession.php`, `resources/js/types/archive.ts`, `ParishForm.vue`, seeder and parish tests use legacy fallback alongside structured confessions.
- `app/Actions/SaveArchiveRecord.php` is the shared write path, also called directly by seeder/tests; direct date input currently bypasses HTTP validation. `SaveArchiveRecordRequest.php` owns complete date validation today. `ReadArchiveRecordInput.php` defines downstream current-state input.
- `ArchiveRecord` model, requests/actions/reader, archive TS types and record form/detail/card need restored metric historical_number. `HouseholdNumberTest.php` already covers household number lifecycle.
- E02 epic, A1, preparation, stories, plans and companions under `_bmad-output/initiative-family-tree-system/`; broader requirements and `_bmad/custom/rules.toml` require scoped contradiction search. User explicitly authorizes documentation/story corrections; preserve statuses and historical provenance without leaving obsolete requirements active.

## Tasks & Acceptance

**Execution:**
- [x] `database/migrations/*simplify_parish_archive*` — forward migration merges legacy confession, drops remaining version columns and legacy confession, retains year checks, adds nullable historical_number, JSON shape checks and settlements parish index; do not modify revision unique indexes.
- [x] Version-related controller/request/model/factory/form/type files above — remove protocol, counters and stale-version messages while preserving transactions and necessary row locks.
- [x] Parish-related files above — use only confessions, remove fallback machinery and obsolete singular payload support; retain existing structured entries and safely expose migrated unknown values.
- [x] `app/Actions/SaveArchiveRecord.php`, `app/Http/Requests/SaveArchiveRecordRequest.php` and minimal shared validation support — consolidate text/date validation across actual write paths, preserving raw Unicode text and nullable partial dates.
- [x] Record model/request/action/reader/types/form/detail/card — restore optional historical metric number through create, display, edit and clear; preserve household behavior.
- [x] `tests/Feature/` affected archive tests — replace obsolete locking expectations with current-state behavior; test populated upgrade preservation, confession merging, number lifecycle, direct invalid input, transaction rollback and retained grouping restrictions. Keep existing test files.
- [x] Existing E02 documents, affected broader requirements and `database-structure.sql` — remove obsolete active requirements, align A1/stories/acceptance/supporting plans and schema reference with actual behavior.

**Acceptance Criteria:**
- Given upgraded data, when both archive flows are used, then current content, stable IDs, grouping and deletion rules remain intact without domain version/history machinery.
- Given populated legacy confession and version fields, when migrating, then only obsolete state metadata is removed and confession information survives without new duplicates.
- Given repeated material creation for a known or unknown year, when saving, then the existing uniqueness restrictions still reject duplicates.
- Given optional metric and household numbers, when entered, displayed, edited or cleared, then each value follows its existing domain and neither acts as record identity.
- Given invalid JSON/text/date payloads on existing write paths, when saving, then no invalid record or partial update is committed.

## Implementation Notes

Initial working-tree snapshot: `/tmp/dreva-e02-baseline-7xcqu4hc`; `inventory.json` records HEAD and tracked/untracked inventory; `files/` captures existing dirty/untracked files. Clean tracked files use recorded HEAD. Compare only task changes against this initial state, including new/deleted paths; never stage/reset/discard prior work. User explicitly approved continuing over dirty state.

## Plan Change Log

## Review Triage Log

| Finding | Verdict | Route | Evidence and disposition |
|---|---|---|---|
| Shared date validation: blank direct components | medium | patch | Laravel skips nonimplicit integer/range rules for blank strings; direct saves cast these to zero. Explicitly reject blank non-null components and test empty/whitespace year, month and day. |
| Remaining expected_version test payload | low | patch | Unused token remains in settlement-reassignment test; remove it to align the test with the current protocol. |
| Revision story still mentions revision number | low | patch | Requirements step 3 When contradicts its updated Then and actual schema; removed obsolete number from that sentence. |

## Design Notes

Full route/high risk because schema changes affect stored user data and shared contracts. No unresolved product decisions: requested current-state policy supersedes earlier version/history decisions. Keep existing structured confession representation; introduce no historical model.

Reuse common validation rather than duplicate calendar business rules in SQL. Two simple JSON shape checks protect storage. settlements.parish_id index supports actual parish counts, scoped listings and deletion checks; no existing index covers it. No speculative indexes or extra revision uniqueness changes.

Boost database tools cannot connect (host PHP lacks PostgreSQL driver); Docker PostgreSQL and Sail are available. Read-only local inspection found zero parish/archive rows, no settlements parish index and all existing revision unique indexes present. Upgrade tests must use populated fixtures; empty local data alone proves no preservation behavior.

## Verification

- Run affected Pest archive files through `docker compose exec -T laravel.test php artisan test --compact ...`, including migration preservation, current-state writes, invalid data, rollback, auth, grouping and numbers.
- Run `vendor/bin/pint --dirty --format agent`, Docker PHPStan, `npm run check`, `npm run types:check`, Docker `npm run build`.
- Test upgrade and fresh-install migration paths on testing database; inspect resulting schema and preserved values. Apply forward migration locally only after populated preservation tests pass; never refresh application DB.
- Verify affected UI flows with available browser tooling; inspect auth and route boundaries. Ask user to run complete `php artisan test --compact` after affected tests pass, as repository instructions require.
- Generate incremental patch against initial snapshot, inspect full inventory/stat/numstat, obtain independent focused correctness/data-integrity review, resolve findings and refresh relevant evidence. No commits.


### Implementation evidence — 2026-12-06

- Implemented a forward transactional migration. Populated upgrade fixtures preserve IDs, raw text/date/citation, grouping, soft deletion and timestamps; known aliases merge once and unknown confession text survives. Malformed confession objects/scalars/periods or record JSON shapes roll back both data merges and schema changes. The migration deliberately refuses `down()` because original legacy spellings/counters cannot be reconstructed.
- Removed book/material version protocol throughout the backend and forms. Necessary row locks, year constraints, revision unique indexes and impact/deletion checks remain. `historical_number` is nullable, non-unique and available through metric create/read/edit/clear/move, UI cards/detail and internal input. Household numbering is retained.
- Shared validation follows the existing `app/Concerns` validation-trait convention in `ArchiveRecordValidationRules`. HTTP and direct saves reject malformed structures, unsupported text keys, unknown events and impossible dates; accepted raw Unicode texts and nullable partial dates retain their values. Unknown migrated confession strings are selectable and preservable; their whitespace is excluded from TrimStrings.
- Updated E02 epic, A1 revision 3, preparation, stories, affected initiative/PRD requirements, schema reference and supporting-document supersession notices. Existing statuses and historical test evidence remain; obsolete historical requirements are not active.
- Broad affected archive run: `docker compose exec -T laravel.test php artisan test --compact` with ArchiveIntegrityTest, MetricBookTest, RevisionMaterialTest, ParishClassificationTest, ArchiveRecordTest, ArchiveRecordInputTest, RemovedArchiveFieldsTest, RevisionHouseholdTest, HouseholdNumberTest, ParishArchiveTest, ArchiveAccessTest, SettlementTest, MetricActSearchTest, ParishActSearchTest and HouseholdSearchTest: **236 passed, 2,879 assertions** (`/tmp/dreva-e02-tests-final.log`). This includes fresh testing-database migrations and populated isolated-schema upgrades.
- After moving shared validation into the existing concern convention: the five affected validation files (ArchiveIntegrityTest, ArchiveRecordTest, RevisionHouseholdTest, HouseholdNumberTest, RemovedArchiveFieldsTest) passed **114 tests, 1,065 assertions** (`/tmp/dreva-e02-validation-final.log`). Two additional DDL rollback cases were then added and ArchiveIntegrityTest passed **28 tests, 144 assertions** (`/tmp/dreva-e02-integrity-final.log`).
- Passed `vendor/bin/pint --dirty --format agent`, Docker `vendor/bin/phpstan analyse --memory-limit=1G`, `npm run check`, `npm run types:check` and Docker `npm run build`. Production build only reported the existing optional fontaine notice. Final backend-only concern refactor was checked with PHPStan and the affected tests; frontend checks preceded that behavior-preserving PHP-only change.
- Applied the forward migration locally with `docker compose exec -T laravel.test php artisan migrate --no-interaction` only after populated preservation tests passed. Read-only schema inspection confirms `confessions` and `historical_number` present, obsolete columns absent. Application DB was not refreshed.
- Browser: `node /tmp/dreva-e02-browser.cjs` checked built Vue assets at 320px and 1366px; metric number card/detail/edit/clear payload, unknown confession visibility/editability and household numbering passed with no console errors/warnings. Results: `/tmp/dreva-e02-browser/results.json`. Inertia responses were fixtures; persistence/auth/grouping are exercised by Pest. Chrome closed and no temporary server/watcher was started. Boost browser logs contained only older entries and were excluded from evidence.
- Incremental changes are compared with the initial dirty snapshot at `/tmp/dreva-e02-baseline-7xcqu4hc`, not HEAD alone. Patch and full inventory: `/tmp/dreva-e02-incremental.patch`, `/tmp/dreva-e02-incremental-inventory.json`. No commits/staging/reset performed. Independent focused correctness/data-integrity review completed; its direct blank-date finding was patched and verified.
- Repository-required final user follow-up: run the complete `php artisan test --compact` suite after affected tests pass.


### Final review and verification — 2026-12-06

- One independent quick reviewer covered the complete incremental patch and surrounding authorization, validation, migration, data and deletion boundaries. The named migration-preservation risk was covered by this review; no separate specialist was needed. Review found one reachable medium defect: blank direct date components bypassed Laravel integer rules and cast to zero. Shared after-validation now rejects these inputs; six empty/whitespace year/month/day cases preserve the stored state. Root inspection confirmed the correction. No unresolved or deferred findings remain.
- Root additionally removed one obsolete expected_version test payload and stale revision-number wording in the story and epic mapping, and corrected one documentation sentence. All raw findings are recorded above; no product scope changed.
- After the correction, root ran all 15 affected archive feature files: **244 passed, 2,911 assertions**, 19.44 seconds. Exact command: `docker compose exec -T laravel.test php artisan test --compact tests/Feature/ArchiveIntegrityTest.php tests/Feature/MetricBookTest.php tests/Feature/RevisionMaterialTest.php tests/Feature/ParishClassificationTest.php tests/Feature/ArchiveRecordTest.php tests/Feature/ArchiveRecordInputTest.php tests/Feature/RemovedArchiveFieldsTest.php tests/Feature/RevisionHouseholdTest.php tests/Feature/HouseholdNumberTest.php tests/Feature/ParishArchiveTest.php tests/Feature/ArchiveAccessTest.php tests/Feature/SettlementTest.php tests/Feature/MetricActSearchTest.php tests/Feature/ParishActSearchTest.php tests/Feature/HouseholdSearchTest.php`. Output: `/tmp/dreva-e02-root-final-tests.log`.
- Final `vendor/bin/pint --dirty --format agent` and `docker compose exec -T laravel.test vendor/bin/phpstan analyse --memory-limit=1G --no-progress` passed. Prior successful npm check/types/build and browser results remain valid: the review patch changed only PHP date validation, tests and documentation.
- Matrix audit: repeated writes are covered by MetricBookTest/RevisionMaterialTest; populated preservation/merge/rollback, invalid JSON/direct inputs, partial dates and metric numbering by ArchiveIntegrityTest; household numbering by HouseholdNumberTest. All covering files ran successfully in the final 244-test run.
- Full path inventory was checked against the initial working-tree snapshot: 55 task paths, no unrelated source edits, no deletions or renames added by this task. Patch refreshed after fixes; earlier user changes remain preserved. The plan is built, without changing epic/story acceptance statuses. No commit was made, following the approved no-commit constraint.
