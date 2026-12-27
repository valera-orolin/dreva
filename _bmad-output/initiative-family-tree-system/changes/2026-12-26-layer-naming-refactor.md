---
status: built
---

# План рэфактарынгу найменняў у слаях E01 і E02

**Мэта:** з радка выкліку павінна быць зразумела, што перад намі: прыкладны сцэнарый, рэпазіторый, мадэль, ID, калекцыя, старонка вынікаў ці стан інтэрфейсу. Архітэктуру і паводзіны не мяняем. Гэта план перайменаванняў, а не пераносу логікі паміж слаямі.

## 1. Дамовіцца пра імёны і праверыць іх на адным зрэзе

| Дзе | Як называць |
|---|---|
| Кантролеры і Form Request | Залежнасць-action называць паводле сцэнарыя: `$manageMetricBook`, `$readParish`, `$saveArchiveRecord`. Рэпазіторый у валідацыі — `$parishRepository`, а не `$repository` або `$parishes`. Стандартныя HTTP-метады `index`, `show`, `store`, `update`, `destroy` пакінуць. Ва ўсіх кантролерах скалярны ID з маршруту называць з суфіксам `Id` непасрэдна ў сігнатуры, калі прывязка і выклікі метаду гэта дазваляюць. Захаваць тып і пазіцыю аргумента, імя параметра ў маршруце і метаданыя `archive_ids`. Для параметраў-мадэляў захоўваць імёны, ад якіх залежыць прывязка. |
| Actions | Імя метаду апісвае прыкладную аперацыю і, калі гэта істотна, яе мэту: `loadBookDetails`, `searchBookRecords`, `listParishOptions`. `handle` пакінуць, калі імя аднамэтавага класа ўжо дае поўны сэнс выкліку, як у `$saveArchiveRecord->handle(...)`. CRUD-глаголы не пашыраць, калі імя аб’екта ўжо здымае двухсэнсоўнасць. |
| Рэпазіторыі | Залежнасці называць з суфіксам `Repository`. У метадах удакладняць форму выніку або ўмову, важную для выкліку: `paginateBookRecords`, `findByParishAndYear`, `hasRecordsIncludingDeleted`. Не дадаваць назву слоя ў кожны метад: `exists`, `save` і `delete` зразумелыя на рэпазіторыі. |
| Мадэлі і даныя | Адна сутнасць — `$metricBook`, ID — `$bookId`, калекцыя — `$metricBooks`, вынік пагінацыі — `$bookRecordsPage`, варыянты выбару — `$metricBookOptions`. У кароткім і адназначным кантэксце `$book`, `$query`, `$form` нармальныя. Імёны Eloquent-сувязяў і фрэймворкавых хукаў не пераймяноўваць дзеля аднастайнасці. |
| Vue і TypeScript | Старонка называе дзеянне карыстальніка, кампанент — падзею ці стан формы, composable — аперацыю, якую ён дае кампаненту. Адрозніваць, напрыклад, `importPreviewRecords` ад `importForm`, `saveOutcomeUncertain` ад `importOutcomeUncertain`. Не пераймяноўваць простае `submit` у лакальнай форме, калі ў ёй толькі адзін відавочны сцэнарый. |

### Першы зрэз: прагляд метрычнай кнігі

У [MetricBookController::show](../../../app/Http/Controllers/MetricBookController.php#L52) зрабіць `ManageMetricBook $books` → `ManageMetricBook $manageMetricBook`; `$details` → `$metricBook`, `$records` → `$bookRecordsPage`. У сігнатуры перайменаваць `int $book` у `int $bookId` і выкарыстоўваць гэты аргумент у целе метаду. У маршруце захаваць `{book}` і метаданыя `archive_ids`. Правесці тое ж перайменаванне залежнасці ў `store`, `update`, `destroy`.

У [ManageMetricBook](../../../app/Actions/ManageMetricBook.php) перайменаваць залежнасці `$books` → `$metricBookRepository`, `$parishes` → `$parishRepository`. Мэтавы выгляд выклікаў:

| Цяпер | Пасля |
|---|---|
| Action: `$books->show($book)` | `$manageMetricBook->loadBookDetails($bookId)` |
| Action: `$books->records($book, $kind, $search)` | `$manageMetricBook->searchBookRecords($bookId, $kind, $search)` |
| Action: `$books->books(...)` / `$books->parishes(...)` | `$manageMetricBook->listMetricBookOptions(...)` / `$manageMetricBook->listParishOptions(...)` |
| Repository: `details` / `records` | `findWithParishAndRecordCounts` / `paginateBookRecords` |

У [MetricBookRepository](../../../app/Repositories/MetricBookRepository.php) не зліваць `find`, `withParish` і `details`: у іх розныя рэжымы загрузкі, а `find` яшчэ прымае `lock`. У `Inertia::optional(...)` абнавіць спасылкі на метады, але не выклікаць іх загадзя; ключы `'book'`, `'records'`, `'books'`, `'parishes'` пакінуць.

## 2. Прайсці астатнія сцэнарыі вертыкальнымі зрэзамі

Перад праўкамі для кожнага зрэзу адзначыць кандыдатаў з рашэннем **перайменаваць / пакінуць**, знайсці ўсіх спажыўцоў і праверыць, што назва адпавядае рэальнаму выніку або пабочнаму эфекту. Пераймяноўваць дэкларацыю і ўсе яе выклікі ў адной змене; не замяняць аднолькавае слова глабальна ў розных слаях.

| Зрэз | Што праверыць і з чаго пачаць |
|---|---|
| **E02: парафіі і кнігі** | `ParishController` → `ReadParish` / `ManageParish` → рэпазіторыі і Form Request. `ReadParish $parishes` → `$readParish`; `ReadParish::books` → `searchBooksWithOptionalActResults`: метад вяртае старонку кніг і, пры наяўнасці запыту, асобную старонку актаў, а не проста кнігі. У `SaveMetricBookRequest` і `SaveSettlementRequest` удакладніць залежнасці ў `rules` / `after`, уключаючы замыканні. |
| **E02: населеныя пункты, рэвізскія матэрыялы, двары** | `SettlementController`, `RevisionMaterialController`, `HouseholdController` → actions → рэпазіторыі, мадэлі і Form Request. `ManageSettlement $settlements` → `$manageSettlement`; `ManageRevisionMaterial $materials` → `$manageRevisionMaterial`. Кандыдаты: `ManageSettlement::names` → `listSettlementNamesInParish`, `ManageRevisionMaterial::inSettlement` → `searchMaterialsWithOptionalHouseholdResults`, `households` → `searchMaterialHouseholds`. У рэпазіторыі асобна паказаць, дзе пагінацыя матэрыялаў, а дзе запісаў. |
| **E02: архіўныя запісы і імпарт** | Праглядзець `ArchiveRecordController`, агульныя для актаў і двароў actions і валідатары, `ArchiveRecordSaveCommand`, `ImportMetricBookRecords` і `ArchiveRecordRepository`. Замяніць залежнасці `$read`, `$save`, `$delete`, `$import`, `$repository` на назвы сцэнарыя або рэпазіторыя. Кандыдаты: `ReadArchiveRecord::inBook` → `loadRecordInBook`, `SaveArchiveRecord::inBook` → `saveRecordInBook`, `inMaterial` → `saveHouseholdInMaterial`, `inLockedBook` → `saveImportedRecordInLockedBook`. `ArchiveRecordRepository::importIntoBook` → `runWithBookImportLocks`: рэпазіторый адкрывае транзакцыю і ўтрымлівае блакіроўкі, а сам імпарт робіць callback. У прыватных метадах адрозніваць пошук дубля, валідацыю і захаванне; не мяняць парадак гэтых аперацый. |
| **E02: слоўнік прозвішчаў** | `SurnameController`, `ParishSurnameController`, Form Request → `ReadSurnames`, `SaveSurname`, `ManageSurnameMembership` → `SurnameRepository`. Адрозніць запіс у слоўніку ад сувязі з парафіяй. Кандыдаты: `ManageSurnameMembership::detach` → `detachSurnameFromParish`; `ReadSurnames::export` → `exportParishSpellings`, а `SurnameRepository::export` → `iterateParishSurnames`, бо ён вяртае мадэлі, не радкі экспарту. |
| **E01: доступ, уліковы запіс і налады** | Праглядзець `Controllers/Settings`, `Requests/Settings`, `Actions/Fortify`, actions профілю і пароля, `ProfileValidationRules`, `UserRepository`, адпаведныя Vue-старонкі і кампаненты. `UpdateUserPassword $password` → `$updateUserPassword`, `DeleteUserProfile $profile` → `$deleteUserProfile`, `UserRepository $users` → `$userRepository`. Імёны `create` / `reset` у рэалізацыях кантрактаў Fortify не мяняць. |
| **Агульны код і інтэрфейс** | Прайсці `app/Providers`, `app/Concerns`, `app/Rules`, мадэлі, фабрыкі і сідары E01/E02; у `AppServiceProvider` адрозніць `$repositoryClassByRouteParameter` і `$repositoryClass` ад экземпляра рэпазіторыя. Для кожнага зрэзу праверыць таксама `resources/js/pages/{auth,settings,archive}`, адпаведныя кампаненты, layouts, composables і тыпы. Напрыклад, `useArchiveRecordSave`: `submit` → `submitRecordSave` разам са спажыўцом у `RecordForm.vue`; `ImportRecordsForm.vue`: `preview` → `importPreviewRecords`, `submit` → `submitImportStep`, бо першая адпраўка толькі будуе прагляд. Тэсты абнаўляць там, дзе яны спасылаюцца на перайменаваны ўнутраны API. |

Праглядзець і астатнія прыкладныя метады ў гэтых зрэзах, не толькі прыклады з табліцы. Не ўводзіць новыя класы, суфіксы класаў, DTO ці абстракцыі, каб зрабіць назву больш выразнай. Не мяняць залежнасці, SQL, транзакцыі, блакіроўкі, парадак валідацыі, правілы доступу ці UX.

## 3. Абараніць кантракты і праверыць вынік

- Перад пачаткам праверыць `git status --short` і не закранаць чужыя незавершаныя змены. Праверыць базавы стан тэстаў і зафіксаваць ужо наяўныя збоі асобна.
- Захаваць URL, HTTP-метады, імёны і параметры маршрутаў, scope binding і метаданыя `archive_ids`; не змяняць тыпы route-bound параметраў. Не мяняць ключы Inertia props, flash, payload, query і памылак, імёны падзей кампанентаў, сувязі Eloquent або схему БД.
- Пры перайменаванні праверыць не толькі прамыя выклікі, але і `method(...)` як callable, `[$object, 'method']`, named arguments, фабрыкі, мокі і Vue-шаблоны. Не мяняць згенераваныя `resources/js/{actions,routes,wayfinder}` уручную. Калі закрануты экспарт Wayfinder, перагенераваць праз `npm run build` або `php artisan wayfinder:generate --with-form --no-interaction` і праверыць імпарты. Праверыць маршруты да і пасля праз `php artisan route:list --json --no-interaction`.
- Пасля кожнага зрэзу запускаць вузкі набор існых тэстаў: кнігі і пошук — `MetricBookTest`, `MetricActSearchTest`, `ParishActSearchTest`; геаграфія і рэвізіі — `ParishArchiveTest`, `SettlementTest`, `RevisionMaterialTest`, `RevisionHouseholdTest`; запісы і імпарт — `ArchiveRecordTest`, `ArchiveIntegrityTest`, `ImportMetricBookRecordsTest`, `SequentialArchiveIndexingTest`; прозвішчы — `SurnameDictionaryTest`; доступ і налады — `ArchiveAccessTest` і адпаведныя файлы ў `tests/Feature/Auth` і `tests/Feature/Settings`. Напрыклад: `php artisan test --compact --no-interaction tests/Feature/MetricBookTest.php`. Выкарыстоўваць тэставую БД PostgreSQL, не рабочую БД.
- Для закранутых Vue-форм запускаць адпаведныя `node --test tests/Unit/…Test.mjs`, а напрыканцы — `node --test tests/Unit/*Test.mjs`, `npm run check` і `npm run types:check`. Для PHP — `vendor/bin/pint --dirty --format agent` (толькі ў чыстым ад чужых PHP-правак працоўным дрэве), `composer types:check` і `php artisan test --compact --no-interaction`. Не дадаваць тэсты, якія правяраюць само напісанне імёнаў; захаваць усе праверкі паводзін.

**Гатова, калі** ўсе зрэзы прагледжаныя, залежнасці не маскіруюцца пад даныя, а з імя метаду супольна з імем аб’екта зразумелыя аперацыя і істотная ўмова выкліку. У diff застаюцца толькі перайменаванні і патрэбныя абнаўленні спасылак; маршруты, кантракты, вынікі і тэсты захаваныя.

## Вынік выканання

Усе тры пункты выкананы. Найменні правераны на праглядзе метрычнай кнігі і ўжыты ў астатніх зрэзах E01 і E02. Усе 66 маршрутаў супалі з базавым спісам. Перагенерацыя Wayfinder у Sail паказала розніцу толькі ў нумарах радкоў у каментарах.

- У Sail на тэставай PostgreSQL прайшлі 347 мэтавых PHP-тэстаў. Поўны прагон даў той самы вынік, што і базавы: 410 прайшлі, 9 прапушчаны, 1 тэст імпарту падаў праз адсутны файл `NHAB_136-13-196_1803_deaths_04-45.json`.
- Прайшлі 18 JS-тэстаў, Pint, PHPStan, `npm run types:check` і `vp check` для ўсіх 11 закранутых Vue- і TypeScript-файлаў.
- Агульны `npm run check` спыняецца на фарматаванні `MetricActCard.vue`. Асобны запуск лінтара выдае тры папярэджанні ў `ArchiveRecordRecoveryTest.mjs`.
