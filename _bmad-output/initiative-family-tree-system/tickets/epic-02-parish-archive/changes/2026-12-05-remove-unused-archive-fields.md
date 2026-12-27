---
title: Remove fields already removed from archive forms from persistence
created: '2026-12-05'
type: refactor
ticket: ''
status: built
baseline_revision: 0d63c70976a118fe4ff85263691e76bcdd85fceb
route: oneshot
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [focused-correctness-security]
context: []
---

> Актуальнасць 2026-12-06: гэты дакумент захоўвае гістарычныя намеры і сведчанні свайго этапу, а не новыя патрабаванні да бягучай рэалізацыі. Патрабаванні snapshots, токенаў версій, гісторыі праўкаў, асобнай выпіскі, нумара рэвізіі і singular confession замененыя [планам бягучага стану і цэласнасці](2026-12-06-current-state-and-integrity.md) і A1 рэдакцыі 3. Цяпер ёсць толькі актуальны стан; `historical_number` — nullable неўнікальны нумар метрычнага акта, `household_number` — нумар двара, `confessions` — адзіны спіс канфесій. Ранейшыя вынікі праверак не пацвярджаюць новыя змены.



<frozen-after-approval reason="user-owned intent">

## Intent

Completely remove the data fields previously removed from archive forms: record texts.excerpt (metric and household records) and revision_materials.revision_number. Historical_number and record version/history were already removed by the earlier migration. Preserve technical primary/foreign IDs needed for relationships, and unrelated book/material concurrency versions. Remove these obsolete fields from persistence, allowed request payloads, internal read contract, model/factory definitions, frontend state/types, displays and searches. Revision material search becomes year-only.

Success: Given old data, when migration runs, excerpt keys and revision_number disappear while transcription, translation, IDs/parents/dates/citations remain unchanged. Given an old client submitting excerpt, validation rejects it; action-level input cannot persist it, and raw DB writes cannot reintroduce the key. Given revision material create/update/search, year-only functionality and existing auth, duplicate, move and transaction protections continue to work. All record forms and displays show only transcription/translation, with no old revision-number labels or search.

</frozen-after-approval>

## Implementation Notes

- One-shot, medium risk: explicitly authorised schema/data removal across existing shared record contracts. Local read-only inspection found2 archive rows, none with excerpt; no sole-excerpt data or content conversion decision required. Boost DB query unavailable due missing host driver, used Docker PostgreSQL read-only query and Artisan schema inspection.
- Initial snapshot `/tmp/dreva-remove-obsolete-fields-t5jit5yp`; baseline.json stores full HEAD and tracked/untracked inventory, files/ captures initial dirty sources. Clean tracked paths use recorded HEAD. Preserve prior UI work and review only incremental task diff, never cumulative diff. No staging of unrelated changes.
- Code map: forward migration removes JSON excerpt keys and adds no-excerpt CHECK, drops revision_number column; rollback restores empty column/constraint schema only, not discarded values. SaveArchiveRecord whitelists supported texts and duplicate variants, requests allow2 keys. ReadArchiveRecordInput removes selected revision number. RevisionMaterialController/request/model/factory become year-only; preserve its concurrency counter and parent validation. ArchiveRecord PHPDoc/types/form/watch/display lose excerpt. Material/Materials/RecordForm/ArchiveLayout remove revision-number formatting/filter labels.
- Tests: adapt affected legacy feature tests to valid2-variant records while retaining coverage; add upgrade deletion/preservation and no-reintroduction regressions. Migrations remain immutable; use new migration only. No schema/dependency/authentication expansion.

## Verification

- Affected Pest files: ArchiveRecordTest, RevisionHouseholdTest, ArchiveRecordInputTest, RevisionMaterialTest, MetricActSearchTest, ParishActSearchTest; plus new migration contract test and related archive access/book/settlement/parish tests as required by changed fixtures.
- Docker vendor/bin/pint --dirty --format agent and vendor/bin/phpstan analyse --no-progress.
- npm run check; npm run types:check; Docker npm run build.
- Apply new migration after upgrade tests pass. Inspect local schema and count remaining JSON excerpt keys without printing texts.
- Browser preview of create/edit material/household and material year search; no obsolete fields/labels, no runtime errors.

- Implemented: new forward migration removes JSON excerpt keys and revision_number, rejects raw key reintroduction via CHECK. Requests, native action whitelist/duplicate scan, internal contract, model/factory definitions, frontend state/types and material labels/search now support only retained fields. Immutable historical migrations left intact.
- Verification: affected7-file run88passed/997assertions; additional access/book/settlement checks passed. Pint, PHPStan, frontend formatting/lint/types, Docker build and diff whitespace check passed. Browser compiled-assets preview confirmed material payload has no revision_number, household payload no excerpt, no excerpt display and year-only search, with no runtime warnings/errors.
- Local migration applied successfully. Aggregate verification:2archive rows retained,0excerpt keys; historical_number/revision_number absent from relevant tables; archive_record_no_excerpt CHECK present. No private text printed.
- During verification PDO treated PostgreSQL ? JSON operator as binding; changed migration predicates to jsonb_exists and reran affected tests. PHPStan could not infer collect generics for mixed input; native array_intersect_key whitelist preserves supported keys and passed final analysis. No frontend reruns for these backend-only fixes.
- Review: full path inventory/stats showed25expected task paths and813incremental diff lines, bounded against initial snapshot. One independent focused correctness/security reviewer inspected schema/data deletion, auth/validation/action boundaries, internal input and UI contracts/tests: zero findings; broad additional lenses skipped. Preserved shared dirty tree without staging or committing unrelated work.

## Review Triage Log

- focused-correctness-security: zero findings; nothing deferred.
