---
title: 'Дрэва: уваход і галоўная старонка'
type: bugfix
ticket: ''
created: '2026-12-04'
status: built
baseline_revision: '0d63c70976a118fe4ff85263691e76bcdd85fceb'
baseline_snapshot: '/tmp/dreva-login-baseline-1tsytu_w'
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

**Problem:** Старонка ўваходу застаецца англамоўным шаблонам Laravel, а `/` адкрывае Welcome замест працоўнага архіва.

**Approach:** Аформіць уваход у існым стылі «Дрэва»: бэжавы фон #f3ede3, крэмавая паверхня #fcf9f3, вінны акцэнт #792c3d, загалоўкі з засечкамі і беларускія подпісы. `/` накіроўвае госця на лагін, аўтарызаванага карыстальніка з пацверджанай поштай — на парафіі. Звычайны ўваход вядзе на парафіі; intended URL захоўваецца. Непацверджаная пошта патрабуе існага пацверджання.

**Success signal:** Given a guest, when opening `/`, then login opens with the archive branding; given a verified account, when opening `/` or signing in without an intended URL, then the parish directory opens. Given an intended protected page, when signing in, then that page remains the destination. Invalid credentials remain rejected, registration remains closed, and no private archive data is exposed to guests.

</frozen-after-approval>

## Implementation Notes

- Route oneshot: bounded medium-risk navigation and presentation change using existing auth/verified middleware, Fortify and UI components; no authentication policy or storage changes.
- Files: routes/web.php, bootstrap/app.php, config/fortify.php; resources/js/pages/auth/Login.vue and layouts/auth/AuthSimpleLayout.vue; PasswordInput accessibility labels; affected home/auth/archive-access tests.
- Use the existing UX palette from tickets/epic-02-parish-archive/ux-epic-archive-navigation/EXPERIENCE.md. Shared auth shell receives branding; unrelated auth flows retain their form behavior.
- Preserve the existing working tree. Initial hashes and paths are in /tmp/dreva-login-baseline-1tsytu_w/manifest.json; pre-existing dirty files are under files/. Compare dirty files against this snapshot and initially clean files against recorded HEAD. Inspect the complete inventory before review. No cumulative diff.

## Plan Change Log

## Review Triage Log

- Independent focused review: zero findings; intended redirects, email verification, protected archive routes and shared auth components inspected.

## Verification

- Affected home/auth/archive-access tests via docker compose exec -T laravel.test php artisan test --compact (PostgreSQL testing database).
- vendor/bin/pint --dirty --format agent; vendor/bin/phpstan analyse --no-progress.
- npm run check; npm run types:check; npm run build.
- Inspect root redirect and login response locally; inspect rendered login at narrow/wide widths if existing browser tooling is available. Tests do not establish visual UX acceptance.

### Results

- 2026-12-04: affected tests passed in Sail/PostgreSQL: 38 passed, 1 skipped (disabled 2FA), 366 assertions. Root guest redirect also confirmed over HTTP (302 to /login).
- Pint, PHPStan, npm check and Vue typecheck passed on the final code. Docker npm build passed; host build initially lacked permission to replace container-owned output. Existing optional fontaine notice is unrelated; dependencies unchanged.
- Browser inspected at 320, 390 and 1440 px: document width equals viewport width; no horizontal overflow. Screenshots: /tmp/dreva-login-{320,390,1440}.png. Visual acceptance remains with the user.
- Scoped task diff: /tmp/dreva-login-baseline-1tsytu_w/task.diff. Existing archive implementation and user changes preserved; no commit made because shared files contain earlier uncommitted work outside this task.
- Hydrated browser check: email receives initial focus; password toggle is keyboard reachable, switches input to text, updates its Belarusian label and aria-pressed; no runtime exceptions.

### User-requested follow-up: poem and removal of password recovery

- Replaced the introductory copy with the complete user-supplied poem «Продкі» by Алесь Пісьмянкоў, preserving its four stanzas and wording; raised the Д inside its seal by 2 px.
- Disabled Fortify password recovery, removed its login link, obsolete view callbacks and the two unreachable recovery pages. Existing feature-gated recovery tests retained; added checks that both recovery screens and submission endpoints return 404, send no notifications and cannot change an account password.
- Latest verification: auth tests 25 passed / 6 skipped (disabled recovery and 2FA), Pint, PHPStan, frontend lint/typecheck and Docker build passed. Hydrated browser inspection at 320 and 1440 px: four poem stanzas, no recovery link, no horizontal overflow or runtime exceptions. Screenshots: /tmp/dreva-login-poem-{320,1440}.png.

### Laptop height and seal alignment follow-up

- Reduced header/main/footer padding, card padding and heading gaps; compact poem spacing and line-height below 700 px viewport height. Final Д offset is -4 px (lowered 2 px from the immediately preceding preview at the user's request).
- Browser checks: no vertical or horizontal scrolling at 1366×600, 1366×650, 1366×768 or 320×600. At 1366×560 content remains 4 px taller than the viewport. No clipping or overflow hiding introduced.
- Frontend lint/format and build passed; final offset-only change rebuilt. No new behavior tests for styling-only edits.
