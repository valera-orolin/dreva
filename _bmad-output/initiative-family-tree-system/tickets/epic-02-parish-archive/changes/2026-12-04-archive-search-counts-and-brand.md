---
title: 'Архіў: лічыльнікі, пошук, выдаленне і агульны лагатып'
type: bugfix
ticket: ''
created: '2026-12-04'
status: built
baseline_revision: '0d63c70976a118fe4ff85263691e76bcdd85fceb'
baseline_snapshot: '/tmp/dreva-archive-polish-ud8hwjhi'
route: oneshot
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">
## Intent

Disable parish deletion when books or settlements exist and explain on hover/focus. Remove the draft-retention message while preserving retention itself. Display confession periods as «Праваслаўе з 1830 г. · Уніяцтва»; do not append alternative names to that catalog line. On the parish page, put alternative names directly below its main name. Explicit «Усе парафіі» navigation resets catalog search; book-year search gets a reset button. Preserve both parish counts in every nested section. Make archive and login branding identical using the current login seal, typography and Д position.

Given a used parish, then delete is disabled, hover/focus explains why, and it cannot open/submit confirmation. Unused parish deletion retains the existing guarded dialog and backend restrictions. Given a searched catalog, when pressing «Усе парафіі», then its query and results reset. Given a year filter, when resetting, then all books appear from page one. All nested parish contexts include unfiltered book and settlement totals. Both shells render the same shared brand component. Prior archival logic, drafts and errors remain intact.
</frozen-after-approval>

## Implementation Notes

- Oneshot/medium: targeted shared Vue components, navigation and model read metadata. No schema, auth or delete-policy changes.
- Parish model default aggregate loading keeps counts present on route-bound and eager-loaded parish objects; avoid duplicate explicit count loading. One query uses indexed subqueries, not per-row queries.
- Preserve remembered list state for parent return navigation, but explicit catalog entry links use a fresh named route. Book reset clears query/errors/pagination.
- Snapshot /tmp/dreva-archive-polish-ud8hwjhi/files and manifest.json hold initial working-tree contents. Review only the incremental task diff, preserving all preceding work.

## Plan Change Log

## Review Triage Log

- R1 medium / patch: the «Усе парафіі» breadcrumb still used the remembered directory query. Changed this explicit entry link to allParishes() too; the separate parent return retains state. Added a browser regression from a filtered catalog through parish to breadcrumb.

## Verification

- Existing affected parish/classification/settlement/book/archive feature tests plus regression checks for counts on nested pages.
- Pint dirty; PHPStan; frontend lint/typecheck and Docker build.
- Isolated browser fixtures: disabled delete plus tooltip, available delete dialog, fresh catalog navigation, year reset, separate names/confessions, shared branding and no overflow on narrow screens. One independent focused review.

### Verification evidence

- 43 affected tests passed (695 assertions), including unfiltered counts on nested pages and a filtered book list. Pint/PHPStan, frontend lint/typecheck and Docker build passed.
- Browser with isolated production assets/fixtures verifies disabled deletion plus hover reason, unused-parish confirmation, exact confession text and separate names, search clearing and year reset, no draft message, no overflow at 320/768/1366 px, and identical brand geometry/fonts in both shells (40×44 seal, same relative Д position).

- R1 independently rechecked and resolved. Final browser regression confirms fresh breadcrumb navigation with no runtime errors/warnings. Prior working-tree changes retained; no commit made because shared files include preceding work.
