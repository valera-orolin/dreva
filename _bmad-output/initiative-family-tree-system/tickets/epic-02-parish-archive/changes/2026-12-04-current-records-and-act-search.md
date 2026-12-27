---
title: Current records without history or historical numbers, searchable acts
created: '2026-12-04'
type: feature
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

Keep only the current state of each archive record. Remove record versioning, stored revisions/history, and historical numbers from the database, requests, internal contract and UI. Current IDs, parents, texts, dates, notes and citations survive. Applies to metric acts and household records sharing ArchiveRecord. Leave unrelated book/material optimistic locking unchanged. Deletion continues to soft-delete the one current row.

In metric act lists display the Belarusian translation instead of transcription. Add search of transcription and translation, combined with the act-kind filter. Keep literal substring semantics and pagination/filter context; short reset button clears the search.

Success: create/edit/move/delete works without version or historical-number input; repeated edits update one current record, history URLs return404; current data survives schema change; act search matches either text within the selected book/type and previews show translation.

</frozen-after-approval>

## Implementation Notes

- Route oneshot: medium, bounded contract simplification with explicit user authorization to delete histories/numbers. Data deletion is intentional; latest successful write becomes current. No separate architecture needed.
- Initial working tree already contains authorized prior UI changes. Preserve them. Baseline snapshot `/tmp/dreva-no-record-versions-vey1qc8c`, inventory and full HEAD in `baseline.json`, initial dirty/untracked source contents in `files/`. Clean tracked files use recorded HEAD; compare shared files incrementally. Never cumulative HEAD diff for review; do not stage unrelated work.
- Code map: Save/DeleteArchiveRecord actions and ArchiveRecord model own persistence; ReadArchiveRecordInput exposes internal input; three requests and two controllers enforce auth/parents; routes/web.php owns histories. Remove obsolete revision model/factory and History.vue. New forward migration drops archive_record_revisions and archive_records.version/historical_number. Down restores empty schema only.
- Frontend: RecordForm, Record, ArchiveLayout and archive types remove obsolete history/version/number contracts; Book/Material list labels drop numbers. Book page gains q search and translation preview; MetricBookController::show groups both text predicates under book scope and optional kind.
- Acceptance: Given current metric/household data, when migration runs, current IDs/parents/text/dates/citations remain and obsolete schema is absent. Given repeated edits without version tokens, latest state replaces prior state. Given invalid writes or injected persistence failure, transaction retains current state. Given removed history URL, response is404. Given a q term in either text, matching active acts of only the selected book/type are listed; wildcard characters are literal and pagination retains q/kind. Given wide/narrow screens, previews/search fit layout.

## Verification

- Affected Pest files: ArchiveRecordTest, RevisionHouseholdTest, ArchiveRecordInputTest, ArchiveAccessTest, MetricActSearchTest; then dependent archive book/material/settlement/parish tests when references require it.
- `vendor/bin/pint --dirty --format agent`; `vendor/bin/phpstan analyse --no-progress`.
- `npm run check`; `npm run types:check`; Docker `npm run build` (generates Wayfinder).
- Browser preview of book search/reset/type preservation, translation-only preview and responsive record layout; inspect route list for removed history endpoints.
- Apply new migration to local application only after upgrade-preservation regression passes; verify current row count/content before and after without printing private texts.

- Implemented: current-only Save/Delete actions preserve transactional row locking; removed history endpoints/model/factory/page and record version/number fields; translation previews and book-scoped JSON search wired with reset/type preservation. No unrelated book/material counters changed.
- Verification complete: 61 record/input/access/household tests +21 search/book tests +13 dependent material/settlement tests =95 passed. Upgrade regression covers both metric and household rows with legacy version6/number/history; current attributes survive exactly. PHPStan, frontend lint/format/types, Docker build and generated Wayfinder passed. Final diff whitespace check passed.
- Local migration applied successfully. db:table confirms archive_records now11columns, no version/historical_number. Old history routes absent (26archive routes). Browser checks9screens at320/1366 plus search transcription match with translated preview, combined type filter, reset retaining type, no-history record display: pass, no errors/warnings.
- Browser's first synthetic submit happened in same evaluation as custom Input event, before Vue's model propagation; test corrected to await the input update before submitting, then passed. No product fix required.
- Plan verification refinement: upgrade preservation tests prove full payload retention; local schema inspected after apply, no private-text fingerprint query needed.
- Review used incremental task.diff from initial working-tree snapshot, stat/path inventory checked (29expected task paths). Independent reviewer inspected schema/auth/parent/transaction/search/UI contracts: zero findings; skipped broad parallel lenses as prescribed quick review. No commit of shared dirty working tree.

## Review Triage Log

- focused-correctness-security: zero findings; no deferred issues.

## Follow-up — repeated edits and list return (2026-12-05)

- User-authorized bugfix: preserve book/material choices across full Inertia save/validation redirects, and keep edits launched from a book/material list on that original list including search, kind and pagination. Detail-page edits still open the saved record at its current parent. No new dependencies, routes or persistence contracts.
- Route oneshot, low risk: localized view cache and success redirect corrections. Reuse this existing plan; its earlier frozen intent and baseline provenance remain unchanged. Current task baseline snapshot `/tmp/dreva-record-edit-navigation-fjtpktsh`; baseline.json records full HEAD and full tracked/untracked inventory, files/ preserves pre-existing dirty/untracked sources. Compare incremental contents against this snapshot, never cumulative HEAD. Preserve prior work; no staging or commits.
- Code map: Record.vue retains separate typed book/material caches and passes those caches to RecordForm. ArchiveRecordController::update and HouseholdController::update recognize only their canonical original same-origin list Referer and retain its query; all other origins keep existing detail redirects.
- Acceptance: Given a detail form, when saving twice or correcting validation errors, then its required parent choices stay available. Given a filtered/paginated list, when editing or moving a record, then return to the original list/query with updated data. Given a detail page or untrusted Referer, then redirect to the saved record under its current parent.
- Verification for this follow-up: affected ArchiveRecordTest and RevisionHouseholdTest; Pint dirty; PHPStan; npm check and types:check; Docker production build; browser production-assets fixtures for repeated detail edits with optional catalogs omitted, validation retry, list edits and parent moves. Existing earlier verification remains historical; do not rerun unrelated schema tasks.
- Implemented: separate typed optional-choice caches passed to the detail form; only a canonical original list Referer selects the list redirect, retaining query verbatim and excluding external same-path destinations. Moves launched from details retain the existing target-record redirect.
- Review triage: medium / patch — browser reproduced a detail-parent move leaving EditPanel.processing=true after its keyed RecordForm remounted; the new form now immediately emits its initial processing state. Verified both metric and household moves can close/reopen the dialog.
- Final verification: Docker affected2-file Pest run63passed/587assertions; Pint dirty, PHPStan, npm check, types:check and Docker production build passed. Browser production-assets fixtures performed14writes across both flows: repeated detail saves, validation retry with omitted optional catalogs, detail moves and closing/reopening, list edits/moves retaining q/kind/page; no runtime warnings/errors. Fixtures intercepted all writes; real controller redirect/persistence behavior is covered by feature tests including external-Referer refusal. No production data changed.
- Focused review: low-risk separate inspection pass over the complete incremental7-file diff and full inventory, including header-origin guard, optional prop lifecycle, moved-parent form lifecycle and tests; no remaining findings or deferred work. Broad parallel review skipped for this localized correction. Current task changes remain uncommitted.
- Follow-up clarification (2026-12-05): a successful act/household edit must close its modal, keeping the originating list/detail page; failed saves must retain the open form and draft. RecordForm now emits saved only on Inertia onSuccess, each host wires it to EditPanel.closeAfterSave, and the detail form key remains stable across parent moves so the success event reaches its dialog. Validation/network errors do not close it.
- Clarification verification: npm check/types:check and Docker production build passed. Updated browser fixture run verified14successful/validation save attempts across both record kinds plus2network failures: automatic closing after detail/list edits and moves, reopening with choices, query retention, validation retry and draft preservation on failure. No runtime warnings/errors. Existing backend63-test/PHPStan evidence remains applicable because no PHP changed.


## Follow-up — current parent labels in cached record choices (2026-12-05)

- User-authorized bugfix: after editing a book year/parish or revision-material year, add/edit record selectors must display the new metadata without reloading the browser. Preserve optional catalog caching, selected IDs, drafts and validation retries; no backend/data changes.
- Oneshot/low: extend the existing Book.vue/Material.vue catalog watchers to observe the current parent as well. Reconcile only the matching cached entry by stable ID with the authoritative current parent; preserve other destination entries and avoid extra requests or form remounts.
- Initial snapshot `/tmp/dreva-parent-choices-ty1przdb`; baseline.json records full HEAD and tracked/untracked inventory and files/ captures initial dirty contents. Compare current-task changes incrementally against this snapshot, preserving all prior shared work without staging or commits.
- Acceptance: Given a previously loaded record selector, when changing1843to1844 or the book parish and reopening add/edit forms, then current parent labels reflect the saved metadata and IDs stay unchanged. Given another destination selected and a validation error, then destination and draft remain intact.
- Verification: reproduce both stale labels with production assets and synthetic Inertia fixtures, all writes intercepted; repeat the same browser scenario after the fix, including inline edit and validation retry. Run npm check/types:check and Docker npm build, then inspect complete incremental inventory/diff in a separate focused review pass. No PHP inputs changed, so existing backend tests remain applicable.
- Before fix: browser reproduced old1843labels in both book and material selectors after saving1844; book selector also retained the old parish. Runtime errors:0. Browser regression script is `/tmp/dreva-parent-choices-ty1przdb/browser-check.cjs`.
- Implemented: both page watchers reconcile cached parent choices with current parent props by ID whenever the catalog or parent changes. Cached destination lists and form instances remain available across optional-prop omissions and validation redirects.
- Final verification: npm check, types:check and Docker production build passed. The same browser regression that reproduced the defect now passes: book selector shows the new parish and1844, material selector shows1844, inline editors agree, and destination selection/draft survive simulated validation errors. Four writes were intercepted; optional catalogs loaded only once per kind;0runtime errors/warnings and no real database writes.
- Focused review: separate inspection of the complete incremental3-file inventory/diff against the initial working-tree snapshot, including optional props, parent-ID matching, unchanged destination choices and form lifecycle; zero findings/deferred items. Broader parallel review skipped for this localized low-risk change. Diff whitespace check passed. All preceding work remains uncommitted and preserved.


## Follow-up — valid pagination after record moves or filter changes (2026-12-05)

- User-authorized bugfix: when moving or editing the last matching act/household empties the last list page, return to the last valid page while preserving search/type filters. Empty lists settle on page1; valid pages stay unchanged. No schema, write/authorization, or frontend changes.
- Oneshot/low: MetricBookController::show and RevisionMaterialController::show reuse their existing filtered paginator and redirect only when currentPage exceeds lastPage. Replace only page in the current request URL; keep the existing post-save list/detail redirect policy and bound parent scope.
- Initial snapshot `/tmp/dreva-archive-pagination-cw6430rp`; baseline.json records full HEAD and tracked/untracked inventory, files/ preserves pre-existing changed sources. Compare only incremental contents against this snapshot; preserve all earlier uncommitted changes without staging/commits.
- Acceptance: Given21or41matching records and the sole final-page record, when moved to another parent or edited out of its type/search filter, then the original list redirects to page1or2respectively and shows the remaining matches with filters intact. Given an out-of-range empty list, then redirect once to page1 and render a valid empty state.
- Verification: add regressions to ArchiveRecordTest and RevisionHouseholdTest, first reproduce the original failure, then run those files plus MetricBookTest, RevisionMaterialTest, MetricActSearchTest, HouseholdSearchTest and ArchiveAccessTest; Pint dirty, PHPStan, diff inventory/whitespace and separate focused review. PHP-only changes do not require a frontend rebuild.
- Before fix: the new move-from-page2regression failed because the invalid page returned200rather than redirecting to its existing first page.
- Implemented: both list GET actions redirect out-of-range requests to the filtered paginator's lastPage using fullUrlWithQuery, leaving other query parameters intact. Valid page data and optional choice catalogs retain their existing contract; source update redirects and origin guards are unchanged.
- Final verification:9new regression cases passed, then all7affected/related Pest files149passed/2078assertions. Pint dirty, PHPStan and incremental diff whitespace check passed. Existing tests also confirm valid pagination, literal searches, auth boundaries and the original list/detail/external-Referer policy. No real archive writes, migrations or frontend rebuilds required.
- Focused review: separate inspection of the complete incremental5-file inventory/diff against the initial working-tree snapshot, including filtered totals,3to2clamping, empty-list termination, query retention and unchanged authorization/write scopes; zero findings/deferred items. Broader parallel review skipped for this localized low-risk change. Prior shared changes preserved; no commit made.
