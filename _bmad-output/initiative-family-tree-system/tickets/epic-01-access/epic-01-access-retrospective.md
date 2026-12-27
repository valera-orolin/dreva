---
epic: epic-01-access
date: 2026-12-02
verdict: accepted
criteria: declared
headless: false
---

# Рэтраспектыва E01 — Доступ да даследчага праекта

## Epic summary

Правераны [эпік доступу](epic-01-access.md), яго Requirements R1, Constraints C1–C2 і ўсе тры крытэрыі Done when. Карыстальнік не назваў дадатковых рызык. Адзіная [гісторыя ўваходу](tickets/story-01-01-project-access.md), ref 1.1: status `built`, state `review`. `pending_tickets: []`; `built` паводле workflow азначае скончаную распрацоўку, але яшчэ не чалавечую прыёмку.

Інвентар: эпік, гісторыя, [план рэалізацыі](tickets/story-01-01-project-access-plan.md), [падрыхтоўка](decisions/access-decisions.md), tickets.toml і вынікі `tickets.py status/find` прачытаныя. Асобных run folders няма. `.memlog.md` змяшчае гісторыю прадуктовых удакладненняў, але поўных сесій распрацоўкі і сырых гістарычных вывадаў праверак у папцы няма; прычыны дзеянняў распрацоўшчыкаў з гэтага не выводзяцца. `.ai/rules` адсутнічае. Бацькоўская ініцыятыва і поўны PRD не патрабаваліся: R1 і крытэрыі цалкам пераказаныя ў эпіку.

Дыяпазон плана: `bc9bfc49306c6337e9498d79b2eb1febdb15646c..9b318bde3f3bcb9793aa102dd13997e39af1d8c2`. Baseline пацверджаны як продак HEAD; верхняя мяжа выведзеная з HEAD і адзінага implementation commit `9b318bd` («restrict project access to existing accounts»). `git_evidence.py --range … --stories 1.1`: 1 commit, 0 merges, 9 файлаў, 146 дададзеных / 147 выдаленых радкоў, binary gaps няма. Пусты commit.stories не з'яўляецца прабелам: прыналежнасць задае дыяпазон.

Падчас праверкі ў workspace адбылося знешняе перайменаванне `epic-access` → `epic-01-access` і астатніх эпікаў. Актуальны `tickets.py status` паўторна пацвердзіў адну гісторыю `built/review`, без unfinished tickets. Requirements і Done when засталіся нязменнымі. Справаздача перанесеная ў актуальную папку; знешнія змены не ўваходзяць у implementation diff і не прыпісваюцца рэтраспектыве.

## Findings

Пацверджаных дэфектаў, якія патрабуюць выпраўлення або адкладання, не выяўлена.

### Aggregate views

- **Architecture delta — accept as-is.** Серверны кантроль рэгістрацыі застаўся ў Fortify: выдалены толькі feature і register-view callback. Dashboard захаваў `auth` і `verified`; новыя сэрвісы, мадэлі, ролі і залежнасці не з'явіліся. Крыніцы: commit `9b318bd`, [features](../../../../config/fortify.php), [provider](../../../../app/Providers/FortifyServiceProvider.php), [маршруты](../../../../routes/web.php). Граф залежнасцяў выведзены з імпартаў і выклікаў змененых файлаў, без асобнага graph tool.
- **Duplication / pattern divergence — accept as-is.** Змены выкарыстоўваюць існыя Pest feature tests, User factory і Wayfinder. Паралельнага механізму аўтэнтыфікацыі няма. Крыніцы: [AuthenticationTest](../../../../tests/Feature/Auth/AuthenticationTest.php), [RegistrationTest](../../../../tests/Feature/Auth/RegistrationTest.php), [Login](../../../../resources/js/pages/auth/Login.vue). Правераныя ўсе змененыя файлы і непасрэдныя спажыўцы; поўны repo-wide clone analysis не праводзіўся.
- **Size growth — accept as-is.** Найбольшы дадатак — план (103 радкі); production-файлы толькі скараціліся. Provider мае 86 радкоў, Login — 101; Welcome — 436, але эпік выдаліў з яго 7 радкоў. AuthenticationTest вырас на 24 да 101 радка. Аб'ём і структура не сведчаць пра новы god class. Крыніцы: git_evidence.py і фактычныя памеры названых файлаў у HEAD.
- **Spec reconciliation — accept as-is.** Наяўны Dashboard адпавядае вузкаму крытэрыю «наяўная закрытая пачатковая старонка» з [гісторыі, Requirements 1](tickets/story-01-01-project-access.md#requirements). Ён яшчэ змяшчае placeholders; архіў і дрэвы свядома належаць наступным эпікам, а не з'яўляюцца незавершанасцю E01. Захаваны CreateNewUser не мае публічнага endpoint: [vendor route guard](../../../../vendor/laravel/fortify/routes/routes.php) рэгіструе GET/POST толькі пры ўключаным registration feature; актуальны route:list вярнуў `[]`.

### Diff-scope review

`bmad-review` выкананы для поўнага staged diff `bc9bfc4..9b318bd` праз тры незалежныя агляды: adversarial, edge-case-hunter і verification-gap. Кожны вярнуў `[]`; першасныя крыніцы для рэгістрацыйнага guard, middleware, выдаленых спасылак і ўсіх змененых тэстаў дадаткова пераправераныя асноўным агентам. Adversarial lens паўторна праверыў код пры нулявым выніку; квота ў дзесяць заўваг не запаўнялася непацверджанымі сцвярджэннямі. No verification gaps found.

Згадка «during registration» у [VerifyEmail](../../../../resources/js/pages/auth/VerifyEmail.vue) не прапануе стварыць запіс і не адкрывае рэгістрацыю; яна па-за змененым дыфам, а email verification паводле гісторыі захоўваецца. Асобны дэфект або задача з яе не выводзяцца.

## Behavior verification

Паўторна запушчана ў існым Sail runtime:

```text
docker compose exec -T laravel.test php artisan test --compact tests/Feature/Auth tests/Feature/DashboardTest.php tests/Feature/Settings tests/Feature/ExampleTest.php
35 passed, 4 skipped, 118 assertions
```

Пропускі датычацца раней адключанай 2FA; сцэнары доступу і адмовы рэгістрацыі не прапускаліся. Вынік узгадняецца з гістарычным вынікам [плана, Implementation Notes / Review Triage Log](tickets/story-01-01-project-access-plan.md#implementation-notes).

| Крытэрый | Першасная крыніца і вынік |
| --- | --- |
| Done when 1–2: уваход адкрывае адзіны праект | AuthenticationTest «users can authenticate using the login screen»: verified factory account, рэальны POST login, assertAuthenticatedAs, redirect dashboard, GET dashboard 200 і Inertia component Dashboard. Асобнага выбару праекта няма. |
| Закрытая частка без сесіі недаступная | DashboardTest «guests are redirected to the login page»; жывы HTTP GET dashboard даў 302 на login. |
| Няправільны пароль / невядомы запіс | AuthenticationTest: auth.failed у session errors, assertGuest, наступны dashboard перанакіроўвае на login. Login.vue адлюстроўвае errors.email. |
| Выхад закрывае доступ | AuthenticationTest «users can logout»: logout, assertGuest, наступны dashboard перанакіроўвае на login. |
| Done when 3: няма рэгістрацыі | RegistrationTest: GET і POST 404, users count 0, assertGuest; жывыя HTTP GET/POST register таксама 404. У Welcome/Login спасылкі і форма выдаленыя; Register.vue выдалены. |
| Захаваныя наяўныя ахоўныя ўмовы | DashboardTest: unverified account → verification.notice; Auth/Settings tests пакрываюць email verification, password recovery, throttling і налады. |

Жывыя HTTP-запыты выкананыя праз `curl` з кантэйнера да запушчанага web server, па-за Pest: GET `/` 200; GET `/login` 200; госцевы GET `/dashboard` 302 → `/login`; GET `/register` 404; POST `/register` з запоўненымі палямі 404. Гэта пацвярджае runtime-абарону ўваходу і адсутнасць endpoint рэгістрацыі; факт нестварэння запісу асобна даказвае feature test.

**Межы праверкі:** поўны паток паспяховага ўваходу/выхаду праз жывы браузер не праходзіўся: не выкарыстоўваліся ўліковыя даныя карыстальніка і не ствараўся запіс у рабочай БД. Ён правераны інтэграцыйнымі HTTP feature tests; адсутнасць спасылак правераная па Vue templates, без візуальнага браузернага рэндэрынгу. Гэта не пазначаецца як поўная browser E2E праверка.

Дадаткова: `npm run types:check` у Sail — exit 0; `php artisan route:list --path=register --json` — `[]`; `git diff --check` — exit 0. `composer show --direct` пацвердзіў Laravel 13.33.0, Fortify 1.39.0, Inertia Laravel 3.3.4, Wayfinder 0.1.21, Pest 4.7.8. Build, Wayfinder generation і Pint адзначаныя як паспяховыя ў плане; сырых гістарычных логаў няма, у гэтай рэтраспектыве яны не паўтараліся. PHP і Vue код не змяняўся.

## Previous-retro follow-through

E01 — першы эпік у актуальным `tickets.py status`; папярэдняга эпіка і папярэдняй рэтраспектывы няма. Няма ранейшых action items для праверкі пераносу.

## Action items

**0** remediation/spec-reconciliation/process action items: пацверджаных падстаў для іх няма. Наступны адміністрацыйны крок — чалавечая прыёмка і закрыццё праз Sofia (`bmad-agent-po`); гэта не выканана рэтраспектывай. Паводле правілаў праекта карыстальніку прапануецца асобна запусціць поўны набор `php artisan test --compact`; поўны набор не з'яўляецца дадатковым крытэрыем Done when E01.

## Decision records

Ніводнае рашэнне з frozen block, Design Notes або Implementation Notes не прайшло адначасова тэст цяжкай зваротнасці, нечаканасці і рэальнага архітэктурнага кампрамісу. Адключэнне registration feature і выдаленне яго UI — простая зваротная рэалізацыя ўжо прынятай прадуктовай мяжы, а не асобны ADR. ADR не прапаноўваліся і не запісваліся.

## Acceptance verdict

**accepted**, criteria **declared**. Усе тры Done when і ўсе пяць сцэнарыяў гісторыі пацверджаныя рэалізацыяй і паспяховымі інтэграцыйнымі праверкамі; жывая праверка пацвердзіла госцевую абарону і адмову рэгістрацыі. Межы runtime/browser праверкі пазначаныя вышэй. Блокераў і адкладзеных знаходак няма; `pending_tickets` пусты.

**Эпік можна закрыць пасля чалавечай прыёмкі.** Гэты вердыкт — рэкамендацыя на падставе доказаў, а не ўжо атрыманая згода карыстальніка. Статус гісторыі `built/review` і статусы эпіка не змяняліся. Абарону рэсурсаў E02–E06 павінны пацвярджаць іх уласныя прыёмкі, як ужо патрабуе C2 эпіка.

## Open questions

Адкрытых прадуктовых пытанняў, здольных змяніць вердыкт, не выяўлена. Вынік не распаўсюджваецца на будучыя закрытыя рэсурсы і не сведчыць пра выкананне browser E2E або поўнага test suite.
