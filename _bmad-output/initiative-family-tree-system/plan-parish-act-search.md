---
title: Search acts across all years below parish books
created: '2026-12-05'
type: feature
ticket: ''
status: built
baseline_revision: 0d63c70976a118fe4ff85263691e76bcdd85fceb
route: oneshot
route_source: auto
risk: low
review: quick
review_source: pinned
lenses_ran: [focused-correctness-security-self]
context: []
---

<frozen-after-approval reason="user-owned intent">

## Intent

Add a separate text search below the books on the parish's Metric Books page. Search transcription and translation of current acts across all books/years of that parish, using the existing act-search semantics. Keep the year search and book list. Show each result's book year, act kind, readable text preview and link to the act; allow clearing the search and paginating results independently from books. Hide results until a nonblank search is submitted.

Success: Given matching acts in different years of this parish and another parish, text search finds only this parish's acts, even while books are filtered to one year; results navigate to the correct book/act. Given SQL wildcard input, treat it literally; deleted acts are absent. Given clearing/invalid input, show no result list or validation feedback respectively. Given book/result pagination, each retains the other query and page. Existing authorisation remains required.

</frozen-after-approval>

## Implementation Notes

- One-shot, low risk: additive read-only search on an existing authenticated page; no schema/dependency/auth changes. Reuse scoped grouped JSON matching and named Wayfinder links.
- Initial snapshot `/tmp/dreva-parish-act-search-c3qni2n8`; inventory/HEAD in baseline.json and pre-existing dirty/untracked sources in files/. Clean tracked sources compare against recorded HEAD. Preserve prior UI and backend work; use incremental task diff and full path inventory for review. Do not stage shared prior work.
- Code map: app/Http/Controllers/ParishController.php::books validates q(year) and new act_q(text), queries ArchiveRecord whereHas book.parish_id with book eager loading; paginate20 using acts_page. Existing books remain page-based12/year filter. resources/js/pages/archive/Books.vue adds bottom search/results and preserves both search/page states. Existing archive types suffice via intersection ArchiveRecord with book. New tests/Feature/ParishActSearchTest.php covers scope, both texts, literal characters, separate pagination and invalid/blank input.
- Keep existing per-book search unchanged. No extra research or general abstraction needed for one additional query; match the established controller pattern.

## Verification

- Docker php artisan test --compact tests/Feature/ParishActSearchTest.php and affected existing parish classification/count tests.
- Docker vendor/bin/pint --dirty --format agent; vendor/bin/phpstan analyse --no-progress.
- npm run check; npm run types:check; Docker npm run build.
- Browser preview: search appears below books; combined year/text queries, results links, reset, paginator parameters and narrow viewport layout.

- Implemented controller props actSearch/acts, grouped escaped text query scoped to parish through book, book eager loading and independent acts_page. Existing book year/page and new act search/page survive the other form and pagination. Results appear below books, link to correct act and prefer translation for previews.
- Final checks: 32 affected Pest tests passed (409 assertions), Pint passed after ordering one import, PHPStan passed, frontend format/lint/types passed, Docker build passed, diff whitespace clean.
- Browser preview with production assets at320/1366 passed placement below books, transcription match with translated preview, result route generation, preservation of year query, matching acts from another year, acts pagination and reset retaining year. No runtime warnings/errors. Screenshots visually inspected.
- Focused review inspected all375 lines of incremental task.diff across4 expected paths, including tests and plan, against the saved initial tree. Checked grouped OR scope, verified auth, soft-delete filtering, literal wildcard escaping, eager loading, independent page names and form state. Zero findings; broad additional lenses skipped for low risk localized work. No unrelated changes staged or committed in the shared dirty tree.

## Review Triage Log

- focused-correctness-security-self: zero findings; nothing deferred.
