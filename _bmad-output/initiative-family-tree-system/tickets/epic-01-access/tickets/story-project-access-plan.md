---
title: Closed project access with public registration disabled
type: feature
ticket: 1
created: '2026-12-02'
status: built
baseline_revision: 'bc9bfc49306c6337e9498d79b2eb1febdb15646c'
route: full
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

**Problem:** The single research project must accept an existing, prepared database account, while visitors must have no way to create an account. The starter currently exposes public registration through Fortify and links on the welcome and login pages.

**Approach:** Disable Fortify registration, remove the public registration entry points and unreachable registration page, and prove the existing authenticated dashboard flow still works. Success means a prepared account reaches Dashboard, guests and failed logins cannot reach it, logout ends access, and direct registration requests cannot create users.

## Boundaries & Constraints

**Always:** Preserve login, password recovery, email verification, login throttling, settings, and the dashboard's existing auth/verified middleware. Account preparation remains an external prerequisite performed manually in the database. Keep current route names and redirects for supported features. Use installed package APIs and the existing Pest/factory conventions.

**Never:** Add account creation UI, commands, seeders, roles, project selection, invitations, or a new project model. Do not weaken email verification to accommodate manually prepared accounts. Do not implement archive, processing, or trees belonging to E02–E06. Do not change dependencies or delete test files.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Prepared account | Existing verified user, correct credentials | Login redirects to the existing Dashboard; its contents are accessible | No error |
| Wrong password | Existing account, incorrect password | User remains a guest and cannot access Dashboard | Visible login validation error |
| Unknown account | Email absent from database | User remains a guest and cannot access Dashboard | Same login failure contract |
| No session | Guest directly requests Dashboard | Redirect to login; no protected contents returned | Existing authentication middleware |
| Logout | Authenticated user logs out, then requests Dashboard | Login required again | Session invalidated by existing logout flow |
| Registration screen | Visitor requests former /register address | No registration form available | Not found |
| Registration submission | Visitor posts valid account data to /register | No new user and no authenticated session | Not found |
| Public navigation | Visitor opens Welcome or Login | Login and recovery remain available; registration is not offered | No broken imports after route generation |

</frozen-after-approval>

## Code Map

- `config/fortify.php`: baseline features include registration, reset passwords and email verification; two factor authentication was already disabled. Remove only registration.
- `routes/web.php`: Welcome is public; Dashboard uses auth and verified. Reuse unchanged.
- `app/Providers/FortifyServiceProvider.php`: login/reset/verification views and five-attempt rate limiter already exist; remove the obsolete registration view callback only.
- `resources/js/pages/Welcome.vue`, `resources/js/pages/auth/Login.vue`: both import and offer the register route. Remove those entry points, preserving supported links and forms.
- `resources/js/pages/auth/Register.vue`: imports the generated registration store route; remove this unreachable page to keep generation and type checking consistent.
- `tests/Feature/Auth/RegistrationTest.php`: existing tests are gated on enabled registration. Update this file to enforce disabled registration rather than silently skipping coverage.
- `tests/Feature/Auth/AuthenticationTest.php`, `tests/Feature/DashboardTest.php`: reuse and strengthen the current login/logout, failure, throttling and protected-page tests. `User` implements MustVerifyEmail; factory defaults provide a verified account.
- `vite.config.ts`: Wayfinder plugin generates form variants. Generated route/action directories are excluded from lint; regenerate through the existing tooling rather than editing generated code.
- Installed: Laravel 13.33.0, Fortify 1.39.0, Inertia Laravel 3.3.4, Wayfinder 0.1.21, Pest 4.7.8. Frontend declares Inertia Vue 3 and Vue 3.5. No `.ai/rules` directory exists.

## Tasks & Acceptance

**Execution:**
- [x] `config/fortify.php`, `app/Providers/FortifyServiceProvider.php` — disable registration and remove its unused view callback without altering other authentication features.
- [x] `resources/js/pages/Welcome.vue`, `resources/js/pages/auth/Login.vue`, `resources/js/pages/auth/Register.vue` — remove registration links/imports and the obsolete page, preserving all supported navigation.
- [x] `tests/Feature/Auth/RegistrationTest.php` — replace registration-enabled expectations with GET/POST refusal checks, database non-creation and guest assertions. Keep the test file.
- [x] `tests/Feature/Auth/AuthenticationTest.php`, `tests/Feature/DashboardTest.php` — close coverage gaps for successful login followed by protected access, visible errors for incorrect/unknown credentials, logout followed by denied access, and existing verification protection. Reuse current tests rather than duplicate their scenarios.
- [x] `vite.config.ts` tooling — regenerate Wayfinder, check frontend imports and build, and inspect Welcome/Login for absent registration links. No Vite configuration change is planned.

**Acceptance Criteria:**
- Given each state in the matrix, when its request is made, then its observable result matches the matrix.
- Given an unverified existing account, when it requests Dashboard, then existing email verification requirements still apply.
- Given existing authentication features, when their affected regression tests run, then login throttling, password recovery, verification and settings continue to pass.

## Implementation Notes

- Disabled only Fortify registration; removed the registration view callback, Welcome/Login entry points, and unreachable Register page. Existing authentication middleware and other enabled features are unchanged.
- Strengthened existing Pest files rather than adding duplicate tests. Registration tests now run unconditionally and prove GET/POST /register return 404, leave the database empty, and leave the visitor unauthenticated.
- Verified in Sail: Auth/Dashboard/Settings — 34 passed, 4 skipped, 117 assertions. Skips are existing tests for disabled two-factor features; all project-access scenarios ran and passed. Host PHP lacks pdo_pgsql and host Node 18 cannot build this toolchain, so the existing Sail runtime was used.
- Parent independently reran the affected tests with the same passing result. Wayfinder generation, TypeScript checking, production build, Pint and whitespace checks passed. Route listing reports no registration routes; this is the expected result of its filtered query.
- Matrix audit: prepared login, wrong password, unknown account, logout, guest access, registration screen and registration submission are covered by passing AuthenticationTest, DashboardTest and RegistrationTest cases. Unverified access is covered by DashboardTest. Login rendering is covered by AuthenticationTest; public Welcome rendering by ExampleTest. Registration link removal is a presentation-only change inspected directly in both Vue templates, following the approved manual verification and project exemption from new tests for presentation-only changes. Login, Dashboard and password recovery links remain intact.
- Generated route/action files and build assets are ignored artifacts and are not hand-edited or committed. No dependency or Vite configuration changes were needed.

## Plan Change Log

## Review Triage Log

- Quick independent review completed: no findings, no patches and no deferred work. All execution tasks are complete. Additional public Welcome smoke test passed (1 test, 1 assertion); total verification is 35 passed and 4 existing disabled-feature skips.

## Design Notes

Use Fortify's feature switch as the single server-side registration control; do not introduce a parallel route or middleware mechanism. Remove the obsolete Vue page because Wayfinder will no longer generate its registration route. Retain the existing user creation action unless removing it is necessary for correctness; with registration disabled it has no public endpoint. No shared abstraction is needed for this small change.

## Verification

**Commands:**
- `php artisan route:list --path=register` — no registration routes.
- `php artisan test --compact tests/Feature/Auth tests/Feature/DashboardTest.php tests/Feature/Settings` — affected authentication, access and settings tests pass; use the configured testing database through Sail if required by the local environment.
- `vendor/bin/pint --dirty --format agent` — PHP formatting passes after fixes.
- `php artisan wayfinder:generate --with-form --no-interaction` — generation succeeds without registration routes.
- `npm run types:check` — no imports of removed routes remain.
- `npm run build` — frontend build succeeds; use the existing Sail environment if needed.
- `git diff --check` — no whitespace errors.

Inspect Welcome and Login templates for absent registration links and preserved login/recovery links; HTTP response assertions alone do not render Vue templates. Request the user run the complete suite with `php artisan test --compact` after affected tests pass, as required by project instructions.
