---
title: 'Архіў: канфесіі, тыпы населеных пунктаў і кароткія дзеянні'
type: feature
ticket: ''
created: '2026-12-04'
status: built
baseline_revision: '0d63c70976a118fe4ff85263691e76bcdd85fceb'
baseline_snapshot: '/tmp/dreva-classification-94oog1jf'
route: oneshot
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
context: []
---

> Актуальнасць 2026-12-06: гэты дакумент захоўвае гістарычныя намеры і сведчанні свайго этапу, а не новыя патрабаванні да бягучай рэалізацыі. Патрабаванні snapshots, токенаў версій, гісторыі праўкаў, асобнай выпіскі, нумара рэвізіі і singular confession замененыя [планам бягучага стану і цэласнасці](2026-12-06-current-state-and-integrity.md) і A1 рэдакцыі 3. Цяпер ёсць толькі актуальны стан; `historical_number` — nullable неўнікальны нумар метрычнага акта, `household_number` — нумар двара, `confessions` — адзіны спіс канфесій. Ранейшыя вынікі праверак не пацвярджаюць новыя змены.



<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">
## Intent

Implement the user's archive refinements together: short action buttons, catalog without a remembered working parish and with book/settlement counts; multiple enum-based parish confessions (Праваслаўе, Каталіцызм, Уніяцтва), each with an optional start year; enum select for the 18 requested settlement types; explicit parish delete button with a site-styled confirmation dialog; breadcrumbs stopping at the current settlement rather than anticipating revision work; use «рэвізскія казкі» throughout the visible revision interface.

Confession rows can repeat a denomination with different start years to represent returns. Unknown years remain null. Preserve existing free-text classification data and all established archival records, forms, errors, concurrency and access guards. No dependency changes.

Given the catalog, then all rows show both counts and no working parish; given a selected parish, then all three section links remain. Given several confession rows with optional valid years, when saved/reloaded, then all rows persist; invalid enums/years fail without changing data. Given a settlement type select, then every requested type is selectable and arbitrary new types are rejected. Given parish deletion, then native browser confirmation is absent and guarded confirmation uses the site's dialog. Given a settlement overview, then breadcrumbs end at the settlement and only explicit navigation opens its revision-tales list. All action buttons fit their labels and remain usable at 320 px.
</frozen-after-approval>

## Implementation Notes

- Medium risk, oneshot: additive nullable JSON column, existing validation/controllers/forms and established Dialog; no authentication or archival-deletion contract changes. Initial Artisan scaffolds were generated immediately before snapshot; their four known-new paths are explicitly excluded from the baseline inventory.
- Snapshot: /tmp/dreva-classification-94oog1jf/files and manifest.json. Compare only this task's changes against that initial working tree; preserve all earlier work. Boost schema tool returned an empty table list; inspected the committed schema migration as fallback before defining the additive migration.
- Backend: Confession and SettlementType enums, additive parish confessions migration, model cast, nested validation, searchable confession rows, counts and shared enum choices. Legacy classification remains available; avoid destructive backfills or enum-casting unknown legacy settlement strings.
- Frontend: parish/settlement selectors and display, short buttons, reusable guarded confirmation dialog, catalog counts/context, breadcrumb correction and terminology. Existing data routes remain stable.

## Plan Change Log

## Review Triage Log

- R1 medium / patch: unknown historical settlement types blocked unrelated edits. Permit only the existing stored value on update; keep it selectable as a legacy value while new arbitrary types stay rejected. Covered by update-preservation and create-rejection test.
- R2 medium / patch: displayed normalized legacy confessions did not match catalog search. Added enum legacy aliases to the null-JSON legacy search branch; explicit clearing still excludes old values. Covered for all three denominations and clearing.
- R3 low / patch: server validation failures retained the old revision terminology. Updated the remaining visible strings in the relevant controllers/action without changing behavior.

## Verification

- New classification request/persistence/search tests and existing affected parish/settlement/archive tests via Sail/PostgreSQL.
- Pint dirty; PHPStan; frontend lint/typecheck and Docker build; additive migration applied locally after tests.
- Browser with isolated fixtures: short buttons, catalog counts/no context, select rows/years, dialog confirm/cancel, settlement breadcrumb and narrow widths. Independent focused review of the scoped diff.

### Verification evidence

- Final affected feature tests: 102 passed, 1607 assertions (Sail/PostgreSQL). Pint, PHPStan, frontend lint/typecheck and Docker production build passed.
- Nullable parish confessions migration applied locally successfully; no legacy text or archival rows rewritten. Legacy settlement strings preserved during unrelated edits and excluded from new free-text entries.
- Browser checks use production assets and synthetic Inertia fixtures without real database writes. Catalog has counts and no working parish; add button is about 155 px wide; 3 confession choices and optional years, 18 settlement types, correct settlement breadcrumb depth, site confirmation/cancel and failure feedback verified at 320/768/1366 px with no horizontal overflow or runtime errors.

- Independent recheck: R1–R3 resolved; no further concrete defects. Final browser check also preserves an existing пагост value in the settlement select. No commit made because shared files include earlier uncommitted work.

## Follow-up — parish labels and annual uniqueness (2026-12-05)

- User requested parish names in household material choices and at most one known-year revision material per settlement and one annual metric book per parish. RecordForm labels now include parish, settlement and year. The existing book validation/composite database uniqueness already enforces its part; verified existing creation/update/race tests unchanged. Unknown revision years remain nullable and may repeat.
- New forward migration adds revision_materials(settlement_id, year) unique index without changing rows. SaveRevisionMaterialRequest rejects occupied years while excluding the current material; scope comes from the bound parent, not submitted IDs. Controller translates database unique conflicts after validation to a visible year error; failed creates/updates roll back.
- Boost database schema returned no tables and query failed for missing host driver; inspected actual schema/indexes and duplicate aggregates with read-only Docker PostgreSQL fallback. No known-year duplicates existed. Applied only the new migration locally; verified both annual composite unique indexes. No stored records removed or merged.
- Verification: RevisionMaterialTest + MetricBookTest35passed/571assertions; related household/search/removed-fields55passed/560assertions. New coverage includes known-year duplicate create/update, self-update, different settlement/year, repeated unknown years, database conflict and conflicts appearing after validation. Updated the existing pagination fixture from20same-year materials to20distinct years in the1800s while keeping every pagination/search assertion. Pint, PHPStan, frontend lint/types and Docker build passed. Browser production-assets fixtures confirmed same-named settlements show their different parishes, repeated edits, closing on success and drafts on failures;14writes, no runtime warnings/errors.
- Focused inspection of nullable uniqueness, immutable parent validation, rollback/error handling and UI labels found no remaining defect in this change. No dependencies or commits.


## Follow-up — one unknown-year revision material per settlement (2026-12-05)

- User-authorized requirement supersedes the earlier allowance for repeated unknown years: each settlement may have at most one material with year=null. Known-year uniqueness and independent settlements remain unchanged. No records are merged or deleted.
- Oneshot/medium: extend the existing request validation, including missing-year updates retaining their current year; provide an explicit Belarusian empty-year conflict message for validation and database races. Add a forward partial unique index on settlement_id WHERE year IS NULL; rollback drops only that index.
- Initial snapshot `/tmp/dreva-unknown-year-p2lf4d3v`; baseline.json records full HEAD and tracked/untracked inventory, files/ preserves pre-existing dirty/untracked sources. Compare incremental changes against this snapshot, not cumulative HEAD. Preserve the shared working tree without staging or committing earlier work.
- Local Boost schema/query unavailable (empty table list/missing host PostgreSQL driver); read-only Docker PostgreSQL inspection confirmed existing annual unique constraint and no repeated null-year materials. No data repair needed.
- Acceptance: Given one null-year material, when a second is created with omitted/null/empty year or another material's year is cleared, then reject with a visible year error and retain existing material/household data. Given a different settlement or a unique known year, then allow creation. Given a current null-year material, when retaining its year, then allow update. Given a conflict after validation, then the database rejects and the controller reports the same error with rollback.
- Verification: affected RevisionMaterialTest and RevisionHouseholdTest; related HouseholdSearchTest, SettlementTest and ArchiveAccessTest for the new shared schema; Pint dirty, PHPStan and incremental diff whitespace check. Apply only the new local migration after tests pass and verify its partial unique index. No frontend assets changed, so no frontend rebuild needed.
- Implemented: request checks known and null years with current-row exclusion and retained omitted update years; controller translates null-year database conflicts; new partial unique index enforces one null year per settlement. Updated old fixtures to distinct known years instead of violating the new invariant.
- Final verification: five affected/related Pest files81passed/1122assertions; Pint dirty and PHPStan passed; complete incremental path inventory includes only6expected paths, and diff whitespace check passed. Applied only the new local migration; verified the partial unique index and0duplicate null-year settlement groups. No records removed or merged; no frontend changes.
- Focused review: independent reviewer inspected the complete incremental6-file diff against the initial working-tree snapshot, with request scope/self-exclusion/null handling, migration and race/rollback coverage: zero findings, nothing deferred. Broader review skipped for this bounded change. Earlier uncommitted work preserved; no commit made.
