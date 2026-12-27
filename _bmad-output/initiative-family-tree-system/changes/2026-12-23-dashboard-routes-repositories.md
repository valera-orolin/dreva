# План выдалення Dashboard, спрашчэння маршрутаў і выдзялення рэпазіторыяў

Выканаць тры змены па чарзе. Спачатку выдаліць `/dashboard`, затым спрасціць маршруты і праверыць іх кантракт, пасля перанесці доступ да БД у рэпазіторыі.

## 1. Цалкам выдаліць `/dashboard`

- Прыбраць маршрут `dashboard`, старонку `Dashboard.vue` і пункт навігацыі. У `AppHeader`, `AppSidebar` і `Welcome` прыбраць імпарты `dashboard()` і замяніць спасылкі, якія выконваюць ролю «Дадому», на `home`. Маршрут `/` і Fortify ўжо вядуць у архіў. [routes/web.php](../../../routes/web.php#L14) · [config/fortify.php](../../../config/fortify.php#L76)
- Замяніць сцэнары доступу да Dashboard у `DashboardTest` праверкамі ўваходу праз `/` і адказу `404` на `/dashboard` для аўтарызаванага карыстальніка. У `AuthenticationTest` правяраць абарону рэальнага маршруту архіва. Перагенераваць Wayfinder і сабраць фронтэнд. [DashboardTest.php](../../../tests/Feature/DashboardTest.php) · [AuthenticationTest.php](../../../tests/Feature/Auth/AuthenticationTest.php#L63)

## 2. Згарнуць CRUD-маршруты праз `Route::resource()->only(...)`

Для `parishes` і агульнага `surnames` ужо выкарыстоўваецца `Route::resource()->only(...)`. Астатнія групы можна скараціць паводле табліцы. [routes/web.php](../../../routes/web.php#L20)

| Рэсурс | Дэкларацыя |
|---|---|
| `books` | `resource` для `store`, `show`, `destroy`. |
| `settlements`, `materials` | Укладзеныя `parishes.settlements` і `settlements.materials` з `shallow()`. Спісы і стварэнне застаюцца пад бацькоўскім URL, прагляд і выдаленне захоўваюць кароткія URL. Захаваць існыя імёны маршрутаў спісаў і стварэння. |
| `records`, `households` | Укладзеныя `books.records` і `materials.households` для `store`, `show`, `destroy`. Захаваць параметр `{record}` для абодвух і існыя імёны маршрутаў. |
| Прозвішчы парафіі | Укладзены `parishes.surnames` для `index`, `store`, `show`, `destroy`. Захаваць імёны `archive.parish-surnames.*` і праверку прыналежнасці прозвішча парафіі. |

- Пакінуць асобнымі `import`, `preview`, `attach`, `export` і `parishes.books`. Размясціць `export` перад маршрутам з `{surname}`.
- Пакінуць асобнымі існыя `PATCH`-маршруты `update`. Resource-рэгістрацыя дадала б да іх `PUT`. [Resource controllers у Laravel 13](https://laravel.com/docs/13.x/controllers#resource-controllers)
- Зняць `php artisan route:list --json` да і пасля і параўнаць URL, HTTP-метады, імёны, параметры і middleware для 43 маршрутаў архіва. Праверыць, што статычныя маршруты адкрываюцца і запіс нельга атрымаць праз чужы бацькоўскі рэсурс.

## 3. Увесці `Controller → Action → Repository`

- **Controller і Form Request** прымаюць параметры, правяраюць форму ўваходных даных і ператвараюць вынік action у Inertia response, redirect або HTTP-памылку.
- **Action** трымае бізнес-правілы прыналежнасці, пацвярджэння дубля, пераносу і выдалення. Ён кіруе паслядоўнасцю імпарту і вызначае, якія аперацыі павінны адбыцца атамарна.
- **Repository** выконвае запыты прыкладнога кода, уключаючы запіс, пошук, пагінацыю, загрузку сувязяў і блакіроўкі. Ён вяртае загружаныя вынікі. Транзакцыі і SQL-блакіроўкі выконваюцца ў слоі доступу да даных.

Пачаць з вертыкальнага зрэзу `ArchiveRecordController` і `HouseholdController` → `SaveArchiveRecord` і `DeleteArchiveRecord` → рэпазіторый. Адразу перавесці на яго імпарт і праверыць атамарнасць пакета. Потым перанесці кнігі, рэвізіі, геаграфічныя слоўнікі, прозвішчы і доступ да БД з наладаў профілю. [SaveArchiveRecord.php](../../../app/Actions/SaveArchiveRecord.php#L20) · [ImportMetricBookRecords.php](../../../app/Actions/ImportMetricBookRecords.php#L44)

Для архіўных рэсурсаў перадаваць у action ID, каб пошук мадэлі ішоў праз рэпазіторый. Запыты з праверак у Form Request таксама перанесці ў рэпазіторыі. Захаваць `404` для адсутнага або чужога рэсурсу і памылку валідацыі для няправільнага поля. Гэтую мяжу прымяніць да прыкладнога кода, уключаючы ўласныя Fortify actions. Штатныя запыты Laravel для сесій і аўтэнтыфікацыі застаюцца адказнасцю фрэймворку. [SaveMetricBookRequest.php](../../../app/Http/Requests/SaveMetricBookRequest.php) · [SaveSurnameRequest.php](../../../app/Http/Requests/SaveSurnameRequest.php)

## Крытэрыі гатоўнасці

- `/dashboard` вяртае `404`, а `/` і ўваход вядуць у архіў паводле існага кантракту.
- Маршруты архіва захоўваюць свае URL, імёны, HTTP-метады, параметры і правілы доступу.
- Усе прыкладныя запыты да БД ідуць праз рэпазіторыі.
- Тэсты аўтэнтыфікацыі, доступу, пошуку, дубляў і адкату імпарту праходзяць. Wayfinder перагенераваны, фронтэнд збіраецца.
