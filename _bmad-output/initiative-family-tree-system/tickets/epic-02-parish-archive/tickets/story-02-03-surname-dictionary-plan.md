---
title: '2.3 — Агульны слоўнік прозвішчаў і TXT-экспарт парафіі'
type: feature
ticket: 3
created: '2026-12-06'
status: built
baseline_revision: d3647e6c9e781336cfb88e93e969e8abb149aa14
baseline_snapshot: /tmp/dreva-surname-baseline-c1vezmvq
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
context:
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/ux-epic-archive-navigation/EXPERIENCE.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/arch-epic-parish-archive/a1-technical-contract.md
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** The archive lacks a shared surname dictionary, parish membership and language-specific text exports.

**Approach:** Implement story 2.3 Requirements 1–10 as one feature: global CRUD, parish lists and membership, searchable spelling variants, and TXT export. The story is authoritative except for the decisions below, confirmed by the user on 2026-12-06.

**Decisions:** S1: parish deletion detaches membership only; confirmed permanent deletion is available in the global catalogue. S2: export skips surnames without a primary spelling in the selected language. S3: primary spellings are unique separately per language, ignoring case and surrounding whitespace. Cross-language matches are allowed. Display spelling retains case.

## Boundaries & Constraints

**Always:** Require a verified session and existing bound resources. Keep at least one primary spelling among Belarusian, Russian and Polish; permit many additional spellings. Shared edits affect every linked parish and disclose that effect before saving. Keep mutations atomic and preserve input on failure. Preserve existing parish deletion restrictions for books/settlements; deleting an otherwise unused parish removes memberships but retains dictionary entries.

**Never:** Translate missing spellings, infer people or extract names from records. Change existing acts, households, indexing or accepted E02 behavior. Add dependencies, import, other export formats, versions or history. Redesign E03–E06.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Primary and alternatives (AC1–2) | Create/edit with optional translations and multiple alternatives | Reopening restores all values; at least one nonblank primary remains | All blank primaries rejected even with alternatives; stored values/memberships unchanged |
| Unique dictionary (AC3) | Same-language case/edge-space duplicate, including concurrent creates | One shared identity per normalized spelling; unchanged self-edit and cross-language matches allowed | Visible validation error; DB prevents duplicate commits |
| Global catalogue (AC4) | Entries with or without parish links | Paginated searchable list, detail, create/edit, confirmed delete and multiple memberships | Cancel delete changes nothing |
| Parish list (AC5–7) | Current parish, search, create or select existing entry | Only linked entries; search all main/alternative spellings across pages; attaching twice stays unique; shared edits preserve links | Empty/no-result states show parish; failed create/link rolls back both |
| Deletion (AC8) | Entry linked to several parishes | Parish detach preserves entry and other links; global delete removes entry/links only | Explicit global confirmation required server-side; failure rolls back |
| Export (AC9) | be/ru/pl with search/page active | UTF-8 .txt, one selected primary per line, no header/alternatives; entire parish, missing translations skipped | Unsupported language rejected; empty parish produces empty file |
| Access (AC10) | Guest/unverified session, missing resource or incorrect nested membership | Existing authentication response or 404; no disclosure/mutation | All read/write/link/export routes enforce boundary |

</frozen-after-approval>

## Code Map

- `app/Models/Parish.php`, `app/Http/Controllers/ParishController.php`: existing relationship/count and restricted deletion conventions; retain book/settlement protection.
- `routes/web.php`: archive group already requires auth/verified. Follow explicit nested routes and resource CRUD.
- `app/Http/Requests/SaveParishRequest.php`: typed FormRequest pattern. PostgreSQL is the configured engine; Boost schema inspection returned no tables, so migrations supply existing schema context.
- `resources/js/{layouts/ArchiveLayout.vue,composables/useArchiveNavigation.ts}`: global/sidebar links, parish context, breadcrumbs and remembered list queries.
- `resources/js/pages/archive/{Parishes,Parish}.vue`, `components/archive/{ParishForm,EditPanel,ConfirmDeletion}.vue`: reuse search/pagination, accessible dialogs, confirmation and network uncertainty handling. `app.ts` assigns archive layout automatically.
- `resources/js/types/archive.ts`: shared DTOs and pagination. Generate Wayfinder imports rather than hardcoding URLs.
- `tests/Feature/{ParishArchiveTest,ArchiveAccessTest,ArchiveIntegrityTest}.php`: verified factories, Inertia assertions, rollback and protected endpoint conventions. Laravel 13.33, Inertia 3.3, Wayfinder 0.1, Pest 4.7; Tailwind 4/Vue 3.

## Tasks & Acceptance

**Execution:**
- [x] `database/migrations/*_create_surname_dictionary_tables.php`, `app/Models/{Surname,Parish}.php`, `database/factories/SurnameFactory.php`, `database/seeders/SurnameSeeder.php` — create dictionary and unique membership pivot; add constraints and nonproduction factory support.
- [x] `app/Http/Requests/{SaveSurnameRequest,DeleteSurnameRequest}.php`, `app/Actions/SaveSurname.php`, `app/Http/Controllers/{SurnameController,ParishSurnameController}.php`, `routes/web.php` — first deliver create/open/attach through every layer, then validation, shared edit, global membership management, search, detach/delete and export.
- [x] `resources/js/pages/archive/{Surnames,Surname,ParishSurnames}.vue`, `resources/js/components/archive/SurnameForm.vue`, existing layout/navigation/types/parish overview — implement the complete Belarusian flow using existing primitives; existing-selection search runs server-side across the dictionary.
- [x] `tests/Feature/SurnameDictionaryTest.php`, `tests/Feature/ArchiveAccessTest.php` — prove all matrix outcomes, including normalized database uniqueness, idempotent membership, rollback, protected export and preservation of unrelated records.
- [x] Run required checks; independently review deletion/access and task-specific changes; resolve findings and record evidence here.

**Acceptance Criteria:** Given the story's ten scenarios and confirmed S1–S3, when the implemented flows are exercised, then every matrix outcome holds. Given narrow screens and keyboard navigation, when using lists/dialogs, then parish context, errors, focus and confirmation remain usable.

## Implementation Notes

Baseline inventory and initial dirty/untracked contents are preserved in `/tmp/dreva-surname-baseline-c1vezmvq`. Clean tracked files compare to recorded HEAD; pre-existing changes compare to snapshot contents. Inspect the complete path inventory and generate an incremental unified patch, including new files, before review. Preserve existing initiative/epic/ticket edits; do not stage, commit or modify the story. Reuse this baseline on resumption.

## Plan Change Log

## Review Triage Log

| Finding | Verdict / route | Evidence / disposition |
|---|---|---|
| `SaveSurnameRequest.php`, malformed primary value reaches duplicate callback | medium / patch | `bail` now stops arrays/numbers before string operations; malformed-input regressions passed. |
| `SaveSurname.php`, stale parish edit could restore detached membership | medium / patch | Membership is rechecked under the locked surname row; stale-edit regression passed. |
| `ArchiveLayout.vue`, global navigation lacked the named peer entry | low / patch | Added «Усе прозвішчы» beside «Усе парафіі» and compact parish context links; frontend checks passed. |
| Suggested sidebar restoration | false / rejected | Current accepted layout is single-column; requirement is met by existing header/context navigation without a sidebar. |

Independent `quick` reviewer inspected the complete 22-file incremental patch against the acceptance matrix, including the named high-risk shared deletion/access boundary: **zero actionable correctness/security findings**. No additional lens was needed because that boundary was explicitly covered. No deferred findings. Parent inspection covered every source/test section and confirmed each matrix row has passing regression coverage. Browser UX acceptance remains a stated verification limit.

## Design Notes

Full route retains declared high risk: shared edits/deletion affect multiple parishes. Use nullable primary columns plus normalized keys with per-language unique indexes; normalize consistently in the save path and translate recognized unique violations into form errors after transaction rollback. Prevent line breaks in spelling fields so export stays one surname per line. Store additional variants as a JSON list following dictionary conventions. Use a composite unique pivot and cascade only membership rows. Keep existing patterns, extracting only shared surname save/validation logic used from both entry points. Search before pagination; stable ordering uses available primary spelling and ID. Export ignores list filters and streams selected nonnull primary spellings.

## Verification

- `php artisan test --compact tests/Feature/SurnameDictionaryTest.php tests/Feature/ArchiveAccessTest.php tests/Feature/ParishArchiveTest.php tests/Feature/ArchiveIntegrityTest.php` — affected behavior and existing boundaries pass.
- `vendor/bin/pint --dirty --format agent` — PHP formatting passes.
- `composer types:check` — PHPStan passes.
- `npm run check`, `npm run types:check`, `npm run build` — frontend checks/build pass after Wayfinder generation.
- Inspect global/parish journeys, confirmation cancellation and responsive keyboard behavior; record actual evidence and any browser limitation. Ask user to run `php artisan test --compact` after affected tests pass.

### Actual execution evidence — 2026-12-06

- All implementation tasks delivered. `SurnameDictionaryTest` plus `ArchiveAccessTest`, `ParishArchiveTest` and `ArchiveIntegrityTest`: **77 passed, 993 assertions**, using `docker compose exec -T laravel.test php artisan test --compact ...` (7.65s). Covers three languages, generated DB uniqueness including Unicode edge whitespace, malformed input, shared memberships, rollback after failed create/edit/delete/detach, nested 404s, access and full-parish exports.
- Sail `vendor/bin/pint --dirty --format agent` and `composer types:check`: pass. Sail `npm run check`, `npm run types:check`, `npm run build`: pass; Wayfinder regenerated. Build emits only the existing optional fontaine notice. Host PHP lacks pgsql and host Node 18 cannot run the installed Vite Plus, so successful checks ran in the already-running Sail container.
- Baseline inventory compared across every tracked and untracked path. Incremental unified patch including new files: `/tmp/dreva-surname-current.patch`; pre-existing initiative/epic/ticket edits and the story are preserved. No dependencies, commits, staging, application-data migration, server or watcher started.
- UI source inspection confirms shared-edit disclosure, cancel-without-submit confirmation, dialog focus primitives, labelled inputs, wrapping layouts, scoped parish context, remembered list queries and failure/uncertain-result messages. **Actual browser, responsive rendering and keyboard journeys remain unverified**: no browser automation tool is available. These require human UX acceptance; passing HTTP/build checks do not prove usability.
- Complete-suite follow-up for the user: `php artisan test --compact` (inside Sail in this environment).

- Finalization: applied only `2026_12_06_192944_create_surname_dictionary_tables.php` to the local Sail application database using `docker compose exec -T laravel.test php artisan migrate --path=database/migrations/2026_12_06_192944_create_surname_dictionary_tables.php --no-interaction`: DONE. Earlier implementation evidence above predates this local migration.
