---
title: 'Парафія, кніга і запіс паводле ўзгодненага макета'
type: bugfix
ticket: ''
created: '2026-12-04'
status: built
baseline_revision: '0d63c70976a118fe4ff85263691e76bcdd85fceb'
baseline_snapshot: '/tmp/dreva-archive-ux-uqjcd1xs'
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

**Problem:** Старонкі парафіі, кнігі і запісу не адпавядаюць прынятаму archive-compact макету; бакавая навігацыя павінна выразна паказваць агляд парафіі, кнігі і населеныя пункты разам.

**Approach:** Перанесці кампазіцыю і афармленне з існага макета: агляд парафіі з двума раздзеламі і лічыльнікамі; кніга з дзеяннямі ў загалоўку, фільтрамі і радкамі актаў; запіс з метаданымі, пераключэннем наяўных тэкставых варыянтаў, чытальнай панэллю і citation. Формы адкрываюцца ў мадальных вокнах з захаваннем чарнавіка пры закрыцці. Захаваць усе палі, адказы на збоі, пацверджанні, гісторыю, даты і існую логіку захавання/выдалення. Не падстаўляць дэманстрацыйныя даныя ў вытворчы архіў.

**Acceptance:** Given any parish, book or record page, when viewing its sidebar, then overview, books and settlements are present together with the correct parish context and active section. Given a parish, then its name/confession are not duplicated and overview cards link to both collections. Given a book, then filters, paginated act rows and create/edit actions follow the compact mockup. Given a record with multiple texts, then each available variant can be selected in a reading panel without losing metadata, citation, notes or history. Given an opened form, when closing and reopening it on the same page, then unsaved input remains; Escape, focus and processing guards work. Given a narrow viewport, then navigation collapses and content does not overflow horizontally.

</frozen-after-approval>

## Implementation Notes

- Oneshot, medium: bounded Vue presentation/navigation work; backend persistence, authentication, deletion and history contracts unchanged. One focused independent review after verification.
- Governing evidence: tickets/epic-02-parish-archive/ux-epic-archive-navigation/EXPERIENCE.md and mockups/archive-compact.html; primary layouts are parishContents, recordList, renderMain and renderTree.
- Paths: resources/js/layouts/ArchiveLayout.vue; components/archive/ArchiveHeading.vue and EditPanel.vue; pages/archive/Parish.vue, Book.vue, Record.vue; types/archive.ts if needed for singular record titles. Reuse existing forms, Wayfinder routes and Reka Dialog. Installed Reka supports Dialog root unmountOnHide=false to retain drafts.
- Snapshot /tmp/dreva-archive-ux-uqjcd1xs/manifest.json and files/ preserve initial working-tree contents. Review incremental diff against that state, including pre-existing untracked files; never cumulative HEAD diff. Earlier login and archive work remain untouched.

## Plan Change Log

## Review Triage Log

- R1: medium / patch — deleting an unused parish retained its remembered sidebar links, causing 404s. Added a typed layout-provided invalidation callback invoked only by successful parish deletion; failed deletion retains context.

## Verification

- npm run check; npm run types:check; Docker npm run build.
- Existing affected archive feature tests in Sail/PostgreSQL. No PHP edits planned.
- Browser inspection with isolated, explicitly simulated Inertia fixtures: compare parish/book/record to the actual compact mockup; check all three sidebar links, active context, text variant switching, modal opening/closing/draft retention and 320/768/1366 px widths. No writes or credential changes in the real database.

### Verification evidence

- 75 affected archive feature tests passed (1214 assertions), covering parish, book, record, access and revision-household contracts. PHP source and persistence remain unchanged.
- Frontend lint/format, Vue typecheck and production build passed. Browser checks use production assets with isolated synthetic Inertia responses; no real archive records or users are created or changed.
- Parish/book/record screenshots and browser-check.cjs are under /tmp/dreva-archive-ux-uqjcd1xs/. At 320/768/1366 px there is no horizontal overflow. Text switching, modal Escape/close, draft preservation, body pointer unlock and sidebar retention on catalog navigation passed.

- R1 fix independently rechecked and resolved: successful deletion clears the matching remembered parish after catalog response; validation/network failures retain context. Browser fixtures confirmed both failure-retention and success-clearing. Final lint, typecheck, production build and browser checks passed with zero runtime errors/warnings.
- Final change inventory contains only the intended nine files (eight Vue/TypeScript source files and this plan); prior uncommitted archive/login work preserved. No commit made because shared files contain earlier work outside this task.
