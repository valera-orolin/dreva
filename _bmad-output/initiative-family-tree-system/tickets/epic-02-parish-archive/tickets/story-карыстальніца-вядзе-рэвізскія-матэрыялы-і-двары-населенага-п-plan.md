---
title: 'Settlements, revision materials and households'
type: feature
ticket: 2
created: '2026-12-03'
status: done
baseline_revision: '0d63c70976a118fe4ff85263691e76bcdd85fceb'
route: oneshot
route_source: pinned
risk: high
review: thorough
review_source: pinned
lenses_ran: [blind-hunter, edge-case-hunter, verification-gap, intent-alignment]
review_loop_iteration: 0
followup_review_recommended: false
deferred:
  - summary: >-
      Two simultaneous archive creates with identical text can both bypass the duplicate warning.
    evidence: |-
      Duplicate detection is a read-before-write with no unique text hash or advisory lock. Two concurrent requests can both observe no duplicate and then commit. This is shared story-2.1 behavior; a durable fix needs serialization or a schema-level uniqueness mechanism outside story 2.2's accepted scope.
    location: >-
      app/Actions/SaveArchiveRecord.php:56
    severity: medium
context:
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/tickets/story-карыстальніца-вядзе-рэвізскія-матэрыялы-і-двары-населенага-п.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/epic-02-parish-archive.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/arch-epic-parish-archive/a1-technical-contract.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/e02-preparation-and-handoffs.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/ux-epic-archive-navigation/EXPERIENCE.md
  - _bmad-output/initiative-family-tree-system/tickets/epic-02-parish-archive/ux-epic-archive-navigation/mockups/archive-compact.html
---

> Актуальнасць 2026-12-06: гэты дакумент захоўвае гістарычныя намеры і сведчанні свайго этапу, а не новыя патрабаванні да бягучай рэалізацыі. Патрабаванні snapshots, токенаў версій, гісторыі праўкаў, асобнай выпіскі, нумара рэвізіі і singular confession замененыя [планам бягучага стану і цэласнасці](../../../plan-e02-current-state-and-integrity.md) і A1 рэдакцыі 3. Цяпер ёсць толькі актуальны стан; `historical_number` — nullable неўнікальны нумар метрычнага акта, `household_number` — нумар двара, `confessions` — адзіны спіс канфесій. Ранейшыя вынікі праверак не пацвярджаюць новыя змены.



<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Story 2.1 provides the shared archive record, history, duplicate, conflict and deletion mechanism, but the revision flow has no settlements, revision materials or households. Without it the accepted parish-to-household path and the second dictionary/FK protection cannot be used.

**Approach:** Extend the existing A1 mechanism with authenticated settlement CRUD, optional-year revision materials and revision households. Reuse `archive_records`, immutable snapshots, expected versions, exact duplicate checks and soft deletion; do not create a parallel archive subsystem.

## Boundaries & Constraints

**Always:** Preserve E01 `web` + `auth` + `verified` + CSRF. A settlement belongs to one parish; a material belongs to one settlement and may have null year/number; a household belongs to one material and is one record with all text. Preserve IDs, exact Unicode text, citations and history. Require impact confirmation when a used settlement changes parish. Keep deleted household text/history and parent links.

**Never:** Add historical geography, coordinates, maps, archive catalogues, citations on materials, AI/OCR/parsing, record extraction, trash/restore, new dependencies, commits, ticket closure, or story-2.1 redesign beyond necessary reuse. Do not allow parish/settlement deletion when referenced, including direct requests.

## I/O & Edge-Case Matrix

| Scenario | Input / state | Expected result | Failure handling |
|---|---|---|---|
| Settlement dictionary | Same-name settlements, alternatives, type, note | Distinct IDs; visible in selected parish; one parish required | Blank name/parish rejected; wrong parish context 404 |
| Used settlement edit | Name or parish change; existing material | Same ID/material; derived parish changes; impact confirmation before save | Stale/invalid context rejected without partial change |
| Dictionary deletion | Unused vs referenced settlement/parish | Unused removed; referenced remains | Validation error and direct-request refusal |
| Revision material | Settlement, null or known year/number | Material opens under settlement; unknown year remains visible; no citation | Missing settlement/year range rejected |
| One household | Material, one full text, optional number/citation | One record with all paragraphs; exact strings; version 1 snapshot | Missing material/text rejected; no invented attribution |
| Edit/history | Variants, dates, citation, note | Same ID; every correction in immutable history; at least one nonblank variant | Conflict/failure rolls back atomic state |
| Duplicate | Exact active text in metric act or household elsewhere | Warning with existing-record link; explicit override saves after other validation | Deleted/self/history-only text excluded |
| Move household | Other admissible material | Same ID/text/citation/history; new grouping visible; prior material in snapshot | Invalid target/version rejected without partial move |
| Delete household | Cancel/confirm/stale/repeat | Only confirmed current command soft-deletes; active lists/counts/duplicates/input exclude it; originals retained | Stale/repeat/failure cannot resurrect or add revision |
| Access/context | Guest/unverified/wrong parish-settlement-material-record | No data or mutation | Redirect/401/404 without leakage |

</frozen-after-approval>

## Code Map

- `database/migrations/2026_12_03_071534_create_parish_archive_tables.php` -- A1 tables/constraints already exist; no schema expansion planned.
- `app/Models/{Parish,Settlement,RevisionMaterial,ArchiveRecord}.php` -- relationships/casts/counts; preserve existing.
- `app/Actions/{SaveArchiveRecord,DeleteArchiveRecord,ReadArchiveRecordInput}.php` -- shared mutation, snapshot, duplicate and internal-input mechanism to extend for both parents.
- `app/Http/Controllers/{ParishController,MetricBookController,ArchiveRecordController}.php` -- existing metric flow and parent checks; reuse patterns.
- `routes/web.php` -- protected archive route group; add nested settlement/material/household routes.
- `resources/js/composables/useArchiveNavigation.ts`, `resources/js/layouts/ArchiveLayout.vue` -- remember list state, breadcrumbs and parent navigation for the new hierarchy.
- `resources/js/components/archive/{RecordForm,BookForm,ParishForm}.vue`, `resources/js/pages/archive/{Book,Record,History}.vue` -- form/read/history patterns to extend without regressing metric screens.
- `resources/js/types/archive.ts` -- add settlement/material types and revision record fields.
- `tests/Feature/{ParishArchiveTest,MetricBookTest,ArchiveRecordTest,ArchiveAccessTest,ArchiveRecordInputTest}.php` -- existing coverage and patterns to preserve.

## Tasks & Acceptance

**Execution:**
- [x] `app/Http/Requests/{SaveSettlementRequest,SaveRevisionMaterialRequest,SaveHouseholdRequest}.php`, `app/Http/Controllers/{SettlementController,RevisionMaterialController,HouseholdController}.php`, `routes/web.php` -- add validated, parent-scoped CRUD for settlements/materials/households; extend shared action for both parents and duplicate links.
- [x] `resources/js/composables/useArchiveNavigation.ts`, `resources/js/layouts/ArchiveLayout.vue`, `resources/js/types/archive.ts` -- preserve list query/page, add parish/settlement/material breadcrumbs, sidebar links and parent buttons.
- [x] `resources/js/components/archive/{SettlementForm,RevisionMaterialForm}.vue`, `resources/js/pages/archive/{Settlements,Settlement,Materials,Material}.vue` -- complete create/edit/read/list flows, unknown year visible, impact/deletion/uncertain states.
- [x] `resources/js/components/archive/RecordForm.vue`, `resources/js/pages/archive/{Record,History}.vue` -- support both metric acts and revision households through one form/read/history surface, including move, citation, variants, versions and deletion.
- [x] `tests/Feature/{SettlementTest,RevisionMaterialTest,RevisionHouseholdTest}.php`, existing archive/access tests -- cover every matrix row, direct-request protection, parent isolation, move/history, duplicate across source types and integrated accounting.
- [x] Run affected tests and required checks; append executed evidence, counts, assumptions and limitations below.

**Acceptance Criteria:**
- Given a parish, when a settlement is created or edited, then all dictionary fields persist, same-name entries remain distinct and a used settlement cannot be removed.
- Given a settlement, when a material is created with an unknown year or updated later, then it remains visible and openable through parish -> settlement -> material.
- Given a material, when a full household is saved, edited or moved, then it remains one record with its ID, exact texts, citation and immutable history under the current grouping.
- Given any active text, when an exact duplicate exists in another source, then the user sees the existing record and may explicitly save a new one.
- Given a confirmed household deletion, when lists, counts, duplicates or internal input are read, then the household is absent while stored texts/history/parent links remain.
- Given guest/unverified or mismatched parent requests, when read or mutate, then no research data is disclosed or changed.

## Design Notes

- One `SaveArchiveRecord` action will derive the parent from `metric_book_id` or `revision_material_id`; household requests force `RevisionHousehold`, while metric requests remain restricted to the three act kinds. Snapshot contents stay unchanged.
- Duplicate links choose the existing record's current route: metric act or revision household. Deleted rows remain excluded by the default soft-delete scope.
- A settlement's `parish_id` change requires `confirm_impact` only when materials exist; the materials themselves are not rewritten because their research parish is derived through the settlement.
- UX `EXPERIENCE.md` requires the same hierarchy and unknown-year visibility as the ticket/A1. No contradiction requiring an A1 or requirement change was found. Its generic “рэвізская казка” label is implemented as the technically named “рэвізійны матэрыял”.

## Verification

**Commands:**
- `docker compose exec -T laravel.test php artisan test --compact tests/Feature/SettlementTest.php tests/Feature/RevisionMaterialTest.php tests/Feature/RevisionHouseholdTest.php tests/Feature/ParishArchiveTest.php tests/Feature/MetricBookTest.php tests/Feature/ArchiveRecordTest.php tests/Feature/ArchiveAccessTest.php tests/Feature/ArchiveRecordInputTest.php` -- expected: all pass; failure blocks completion.
- `docker compose exec -T laravel.test php artisan test --compact tests/Feature/DashboardTest.php tests/Feature/Auth` -- expected: E01 regressions pass; existing intentional skip allowed.
- `docker compose exec -T laravel.test vendor/bin/pint --dirty --format agent` -- expected: no formatting changes remaining.
- `docker compose exec -T laravel.test composer types:check` -- expected: PHP static analysis passes.
- `docker compose exec -T laravel.test npm run check && docker compose exec -T laravel.test npm run types:check && docker compose exec -T laravel.test npm run build` -- expected: frontend format/lint/types/build pass.
- `git diff --check` and `docker compose exec -T laravel.test php artisan route:list --path=archive -v` -- expected: no whitespace errors; every archive route behind `web`, `auth`, `verified`.

## Implementation Notes

Baseline before changes: archive/E01 targeted suite **92 passed, 1 intentionally skipped, 1013 assertions**. The working tree already contained the accepted-but-uncommitted story 2.1 implementation and unrelated local changes; they are preserved. No commits are permitted by the user.

### Story 2.2 implementation

- Extended `SaveArchiveRecord` to accept exactly one metric book or revision material, enforce source-kind compatibility, preserve omitted citation/dates during updates, and link duplicate warnings to either archive surface.
- Added protected settlement, revision material and household CRUD. Household routes verify the material context; material creation verifies the selected settlement; material metadata updates cannot move the material to another settlement.
- A used settlement exposes `materials_count`, requires `confirm_impact` only when its parish changes, and remains linked to all materials because research parish is derived through the settlement.
- Unknown revision year/number stays visible and openable. Households remain one `archive_records` row with exact texts, citation, note, historical number and immutable snapshots.
- Household moves preserve the row ID, text, citation and history, support another material in the same or another settlement, and leave the prior grouping in the snapshot.
- Confirmed deletion soft-deletes only the household; active lists, counts, duplicates and internal input exclude it while originals and parent links remain. Referenced settlements and parishes reject direct deletion.
- Escaped literal `%` and `_` in material search, matching the existing dictionary search behavior.
- Rechecked A1 and UX `EXPERIENCE.md`; no requirement or architecture contradiction requiring an A1 change was found.

### Verification evidence

- Archive/revision suite: `92 passed, 1572 assertions`.
- E01 regression: `27 passed, 1 intentional skip, 88 assertions`.
- Pint: passed. PHPStan: `No errors` (69 files). Frontend `check`, `types:check`, and production build: passed; build only reported the optional `fontaine` warning.
- `git diff --check`: clean. `route:list --path=archive`: 28 routes, all with `web`, `auth`, `verified`.
- Matrix audit: every I/O row has at least one passing test; newly added coverage includes material-only impact confirmation, literal search wildcards, optional Inertia catalogues, household note/number persistence, cross-settlement move, invalid target rejection, deleted-household duplicate exclusion, actual form update payload, and household snapshot rollback.
- Assumptions: revision materials stay under their settlement; household moves may target any existing material, including another settlement; historical geography and material moves are not modeled; no browser suite exists in the project.

## Plan Change Log

## Review Triage Log

### 2026-12-03 — Review pass
- verdicts: 18 findings — high 0, medium 6, low 5, false 7, maybe-false 0
- findings:
  - `[low]` `[patch]` Revision material search treats `%` and `_` as LIKE wildcards — escaped the query pattern and added literal-wildcard feature coverage.
  - `[medium]` `[defer]` Concurrent identical archive creates can both bypass duplicate warning — verified shared story-2.1 read-before-write race; durable fix needs schema serialization outside story 2.2.
  - `[medium]` `[patch]` Material-only settlement impact-confirmation branch was untested — added a test proving materials without households still require confirmation on parish change.
  - `[low]` `[patch]` Used-settlement name-only edit without confirmation was untested — added a successful rename assertion with existing material.
  - `[medium]` `[patch]` Settlement `materials_count` used by the edit form was unasserted — added a show-response assertion for a material-only settlement.
  - `[medium]` `[patch]` New optional settlement/material catalogue props were untested — added partial Inertia assertions for settlement, material and household screens.
  - `[medium]` `[patch]` Household historical number and note persistence were unasserted — added create/edit and snapshot assertions.
  - `[medium]` `[patch]` Revision material update tests did not use the form payload — successful update now sends only year, revision number and expected version.
  - `[low]` `[patch]` Settlement list search was untested — added selected-parish, alternative-name and literal-wildcard coverage.
  - `[low]` `[patch]` Material list search was untested — added year, revision-number, settlement-scope and literal-wildcard coverage.
  - `[false]` `[reject]` Settlement stale-edit protection was missing — A1 gives versions to books, materials and records, not dictionary settlements; story 2.2 requires impact confirmation for a parish change, not optimistic locking of dictionary rows.
  - `[false]` `[reject]` Parent context was not fully nested in detail URLs — household routes verify the material and the ticket requires material/parish context checks, not duplicated parish/settlement segments on every route.
  - `[false]` `[reject]` Household move admissibility was unconstrained — the ticket says another admissible material and requires the target material's settlement and parish to be displayed; cross-settlement move is implemented and now covered.
  - `[false]` `[reject]` UI expectations were tested only through HTTP/Inertia — the project has no browser-test dependency, frontend checks/build pass, and no accepted requirement asks to add one.
  - `[false]` `[reject]` CSRF was inherited but not exercised — all routes are in the `web` group and route inspection confirms `web`, `auth`, `verified`; no custom bypass exists.
  - `[low]` `[patch]` Several matrix cells were only covered through the shared metric surface — added household-specific note/number, cross-settlement move, invalid target, deleted-duplicate and snapshot-rollback tests; remaining shared-action behavior retains metric coverage.
  - `[false]` `[reject]` “One full text” was not implemented as a scalar column — accepted A1 models `texts` as transcription/translation/excerpt variants with at least one nonblank value and one household record.
  - `[false]` `[reject]` The review diff was cumulative and included story 2.1 — the user explicitly required preserving all existing uncommitted work; this is review context, not a defect in the change.

## Auto Run Result

Status: built

Implemented story 2.2 on top of the existing archive mechanism: settlement CRUD, optional-year revision materials, full households, move/history/duplicate/delete behavior, dictionary deletion protection, protected routes, and the Vue navigation/forms for the complete parish → settlement → material → household flow.

Files changed: `app/Actions/SaveArchiveRecord.php`; the three new request classes, controllers and archive routes; archive Vue forms/pages/types/navigation; and `SettlementTest`, `RevisionMaterialTest`, `RevisionHouseholdTest` plus the existing access/archive coverage.

Review findings: 10 patched (1 wildcard defect, 8 verification gaps, 1 household-specific coverage group), 1 deferred (concurrent duplicate race), 7 rejected as not defects with evidence recorded above. `followup_review_recommended: false` because no high finding was patched and the work converged after rerunning all gates.

Verification: archive suite `92 passed, 1572 assertions`; E01 `27 passed, 1 skip, 88 assertions`; Pint passed; PHPStan no errors; frontend check/types/build passed; diff check clean; all 28 archive routes protected. No commits, deployment, story closure or epic closure were performed; the working tree remains intentionally uncommitted per user instruction.

Residual risks: the deferred concurrent duplicate warning race remains; browser-level interaction was validated by build/type/static inspection rather than a browser suite because that dependency is not installed.

## Прыёмка карыстальнікам — 2026-12-06

Карыстальнік пацвердзіў завяршэнне абедзвюх гісторый і даручыў закрыць распрацоўку E02. Статус гэтага плана пераведзены built → done праз tickets.py mark; ранейшыя вынікі Auto Run Result захоўваюцца як гістарычныя. Актуальныя сведчанні і вядомае разыходжанне захаванасці выдаленага двара з A1 — у [запісе закрыцця эпіка](../epic-02-parish-archive.md#закрыццё-e02--2026-12-06). Кантракт і код выдалення не змяняліся. Каміт не выконваўся.
