# План новага праекта першаснай апрацоўкі метрычных запісаў

## 1. Мэта праекта

Мэта новага праекта — зрабіць паўнавартасную сістэму, якая прымае сырыя тэксты метрычных кніг, разбівае іх на асобныя гістарычныя запісы, з дапамогай LLM ператварае кожны запіс у строгі JSON, дазваляе чалавеку праверыць і выправіць вынік, захоўвае ўсё ў базе дадзеных і далей перадае нармалізаваныя згадкі людзей у кластарызацыю і пабудову графа.

Галоўны прынцып: LLM не павінен чытаць увесь файл і “сам усё рабіць”. LLM павінен атрымліваць адзін асобны гістарычны запіс і вяртаць структурны адказ па зададзенай JSON-схеме.

## 2. Агульны pipeline

```text
сыры файл
→ імпарт у БД
→ падзел на raw_records
→ LLM-парсінг кожнага raw_record у JSON
→ валідацыя JSON
→ нармалізацыя імёнаў, месцаў, дат, роляў
→ ручная праверка ў UI
→ стварэнне mentions і mention_relations
→ кластарызацыя
→ people / clusters / graph_edges
→ графы і сямейныя дрэвы ў браўзеры
```

Кожны этап павінен захоўваць свой вынік у базе. Гэта дазволіць перазапускаць толькі адзін крок, а не ўвесь працэс з нуля.

## 3. Рэкамендаваная архітэктура

Асноўны праект варта рабіць на Laravel, бо гэта знаёмае і зручнае асяроддзе для CRUD, UI, чаргі задач, аўтэнтыфікацыі і працы з базай.

Рэкамендаваны stack:

```text
Laravel
PostgreSQL
Redis queue
Python worker
LLM API
Inertia + Vue або Livewire
Cytoscape.js для графаў
```

Laravel адказвае за:

- загрузку сырых файлаў;
- захоўванне ўсіх этапаў у БД;
- UI для праверкі запісаў;
- кіраванне задачамі;
- API для Python worker;
- API для графаў.

Python адказвае за:

- Splink;
- цяжкую entity resolution логіку;
- pandas-перапрацоўку;
- эксперыментальныя алгарытмы кластарызацыі;
- магчыма, batch-аналітыку якасці.

LLM API адказвае толькі за:

- разбор аднаго сыравога запісу ў JSON;
- магчыма, другасны аўдыт аднаго parsed JSON супраць raw text;
- прапановы выпраўленняў, але не канчатковае рашэнне.

## 4. Сховішча дадзеных

Галоўнай крыніцай праўды павінна быць база дадзеных, не `.txt` і не `.csv`.

Файлы патрэбныя толькі для:

- імпарту сырых тэкстаў;
- экспарту;
- debug;
- абмену з Python worker;
- архівавання арыгіналаў.

Асноўны стан сістэмы павінен жыць у PostgreSQL.

## 5. Асноўныя табліцы

### source_documents

Захоўвае арыгінальныя загружаныя крыніцы.

```text
id
title
description
raw_text
original_filename
checksum
source_type
created_at
updated_at
```

`raw_text` нельга змяняць пасля імпарту. Калі трэба выправіць сыры тэкст, лепш стварыць новую версію дакумента.

### raw_records

Адзін радок = адзін гістарычны акт: нараджэнне, шлюб, смерць або пакуль невядомы тып.

```text
id
source_document_id
sequence_no
raw_text
suspected_event_type
split_confidence
status
created_at
updated_at
```

Магчымыя `status`:

```text
new
needs_split_review
ready_for_llm
parsed
parse_failed
needs_human_review
approved
rejected
```

### llm_parse_attempts

Захоўвае ўсе спробы LLM-парсінгу. Гэта важна для адладкі і паўтаральнасці.

```text
id
raw_record_id
model
prompt_version
request_json
response_json
response_text
status
error_message
created_at
```

Не трэба пераціраць старыя спробы. Кожны запыт да LLM павінен пакідаць след.

### parsed_records

Актуальны структурны JSON для аднаго raw record.

```text
id
raw_record_id
llm_parse_attempt_id
event_type
event_date
event_location_raw
event_location_normalized
parsed_json
validation_status
human_review_status
approved_at
approved_by
created_at
updated_at
```

### parsed_people

Часовыя асобы ўнутры аднаго parsed record, яшчэ не глабальныя людзі.

```text
id
parsed_record_id
local_id
role
name_raw
patronymic_raw
surname_raw
age_raw
birth_raw
location_raw
sex
notes
confidence
created_at
updated_at
```

### parsed_relations

Сувязі ўнутры аднаго гістарычнага запісу.

```text
id
parsed_record_id
source_local_id
target_local_id
relation_type
confidence
evidence_text
created_at
updated_at
```

Прыклад `relation_type`:

```text
father_of
mother_of
spouse_of
godfather_of
godmother_of
witness_of_marriage
koom_with
```

### mentions

Нармалізаваныя згадкі людзей, якія ідуць у кластарызацыю.

```text
id
raw_record_id
parsed_person_id
mention_code
role
is_virtual
event_type
event_date
first_name_raw
first_name_normalized
patronymic_raw
patronymic_normalized
surname_raw
surname_normalized
sex
age_at_event
birth_year_est
birth_year_min
birth_year_max
location_id
created_at
updated_at
```

### mention_relations

Нармалізаваныя сувязі паміж mentions.

```text
id
source_mention_id
target_mention_id
relation_type
raw_record_id
confidence
created_at
updated_at
```

### clusters

Вынік entity resolution.

```text
id
label
sex
birth_year_est
birth_year_min
birth_year_max
status
created_at
updated_at
```

### cluster_members

```text
id
cluster_id
mention_id
confidence
source
created_at
updated_at
```

### graph_edges

Фінальныя рэбры графа паміж кластарамі.

```text
id
source_cluster_id
target_cluster_id
relation_type
evidence_raw_record_id
confidence
created_at
updated_at
```

### glossaries

Гласарыі лепш перанесці ў БД, а не пакідаць толькі ў `.md`.

```text
name_glossary_entries
surname_glossary_entries
location_glossary_entries
role_dictionary_entries
```

Трэба захоўваць і кананічную форму, і варыянты.

## 6. Этап 1: імпарт сырых дадзеных

Карыстальніца загружае `.txt` або ўстаўляе тэкст у форму.

Сістэма:

1. Захоўвае арыгінальны тэкст у `source_documents.raw_text`.
2. Лічыць checksum.
3. Паказвае preview.
4. Прапануе запусціць падзел на запісы.

На гэтым этапе нельга нічога нармалізаваць або выпраўляць у арыгінале.

## 7. Этап 2: падзел на асобныя гістарычныя запісы

Гэта асобная задача, не тое ж самае, што парсінг людзей.

Спачатку трэба выкарыстоўваць простыя правілы:

- пустыя радкі;
- нумары запісаў;
- даты;
- словы пра нараджэнне, шлюб, смерць;
- структурныя маркеры, калі яны ёсць.

Калі фармат незразумелы, можна выкарыстоўваць LLM, але толькі для задачы segmentation:

```json
{
  "records": [
    {
      "sequence_no": 1,
      "raw_text": "...",
      "suspected_event_type": "Birth",
      "confidence": 0.91
    }
  ],
  "problems": []
}
```

Пасля падзелу UI павінен дазваляць:

- аб'яднаць два raw records;
- раздзяліць адзін raw record;
- змяніць тып падзеі;
- пазначыць запіс як праблемны.

## 8. Этап 3: LLM-парсінг аднаго запісу

Кожны `raw_record` адпраўляецца ў LLM асобным запытам.

У запыт трэба перадаваць:

- сыры тэкст аднаго запісу;
- кароткую інструкцыю;
- строгую JSON-схему;
- дапушчальныя ролі;
- дапушчальныя тыпы падзей;
- некалькі прыкладаў;
- гласарый месцаў, калі ён невялікі;
- правіла не выдумляць адсутныя дадзеныя.

Не трэба перадаваць усю старую спецыфікацыю цалкам. Яе трэба перапісаць у кароткую, машынную інструкцыю.

## 9. Прапанаваная JSON-схема LLM-адказу

```json
{
  "event": {
    "type": "Birth",
    "date": "1843-03-19",
    "date_raw": "19 сакавіка 1843",
    "location_raw": "з Берлежа",
    "notes": null
  },
  "people": [
    {
      "local_id": "MAIN_1",
      "role": "Child",
      "name_raw": "Дар'я",
      "patronymic_raw": null,
      "surname_raw": "Ліннік",
      "age_raw": null,
      "birth_raw": null,
      "location_raw": "Берлеж",
      "sex": "F",
      "notes": null,
      "evidence": "нарадзілася Дар'я Ліннік",
      "confidence": 0.95
    },
    {
      "local_id": "REL_1",
      "role": "Father",
      "name_raw": "Антон",
      "patronymic_raw": "Янавіч",
      "surname_raw": "Ліннік",
      "age_raw": null,
      "birth_raw": null,
      "location_raw": "Берлеж",
      "sex": "M",
      "notes": null,
      "evidence": "бацькі Антон Янавіч Ліннік...",
      "confidence": 0.95
    }
  ],
  "relations": [
    {
      "source_local_id": "REL_1",
      "target_local_id": "MAIN_1",
      "type": "father_of",
      "evidence": "бацькі Антон ...",
      "confidence": 0.95
    }
  ],
  "uncertainties": [],
  "parser_notes": []
}
```

Усе значэнні, якія ўзятыя з тэксту, павінны мець `*_raw`. Нармалізацыя павінна быць асобным этапам.

## 10. Прынцыпы LLM-парсінгу

LLM павінен:

- вяртаць толькі JSON;
- не выдумляць адсутныя імёны, прозвішчы, вёскі;
- захоўваць `?`, калі ў тэксце ёсць няпэўнасць;
- адрозніваць адсутнасць дадзеных ад нечытэльнага фрагмента;
- пазначаць праблемы ў `uncertainties`;
- даваць `evidence` для кожнай асобы і сувязі;
- не рабіць entity resolution паміж рознымі запісамі;
- не вырашаць, што два Антоны Ліннікі з розных запісаў — адзін чалавек.

## 11. Этап 4: валідацыя JSON

Пасля адказу LLM сістэма павінна аўтаматычна праверыць:

- JSON валідны;
- `event.type` адзін з дазволеных;
- `event.date` або валідная дата, або `null`;
- усе `local_id` унікальныя;
- усе relation спасылаюцца на існыя `local_id`;
- ролі з дазволенага спісу;
- няма пустога `people`;
- confidence у межах 0..1;
- няма невядомых палёў;
- калі `event.type = Birth`, ёсць хаця б Child;
- калі `event.type = Marriage`, ёсць Groom і Bride або uncertainty;
- калі `event.type = Death`, ёсць Deceased.

Калі валідацыя не прайшла, запіс атрымлівае статус:

```text
parse_failed
```

Або:

```text
needs_human_review
```

## 12. Этап 5: нармалізацыя

Нармалізацыя павінна быць асобным кодавым этапам пасля LLM.

Нармалізаваць трэба:

- імёны;
- імёны па бацьку;
- прозвішчы;
- месцы;
- ролі;
- даты;
- пол;
- гады нараджэння.

Прыклад:

```text
name_raw = "Іван"
name_normalized = "Ян"

location_raw = "з Бабоў"
location_normalized = "Бабы"
```

Нельга губляць `raw`. Усе нармалізаваныя значэнні павінны быць дабаўкай, а не заменай арыгінала.

## 13. Этап 6: ручная праверка

Гэта крытычны этап.

UI павінен паказваць:

```text
злева: raw_text
справа: structured parsed result
унізе: warnings / uncertainties / validation errors
```

Карыстальніца павінна мець магчымасць:

- выправіць тып падзеі;
- выправіць дату;
- дадаць або выдаліць чалавека;
- змяніць ролю;
- выправіць імя, імя па бацьку, прозвішча;
- дадаць сувязь;
- выдаліць сувязь;
- пазначыць запіс як approved;
- адправіць на паўторны LLM-парсінг;
- пакінуць каментар.

Толькі `approved` запісы павінны ісці ў наступны этап.

## 14. Этап 7: стварэнне mentions

З approved parsed records ствараюцца `mentions`.

На гэтым этапе:

- кожны parsed person атрымлівае глабальны mention id;
- вылічваецца `birth_year_est/min/max`;
- генеруюцца адсутныя імёны па бацьку для дзяцей, калі бацька вядомы;
- ствараюцца віртуальныя бацькі, калі гэта патрэбна;
- ствараюцца `mention_relations`.

Гэта фактычна новая версія таго, што цяпер робіць `parse_records.php`.

## 15. Этап 8: кластарызацыя

Пасля стварэння mentions запускаецца entity resolution.

Рэкамендавана:

- экспартаваць mentions у Python worker;
- запускаць Splink;
- вяртаць вынікі ў `clusters` і `cluster_members`;
- захоўваць усе scores і pairwise candidates;
- паказваць у UI, чаму згадкі аб'яднаныя.

Не трэба хаваць рашэнні кластарызатара. Для кожнага cluster merge пажадана мець тлумачэнне.

## 16. Этап 9: граф

Пасля кластарызацыі `mention_relations` перакладаюцца ў `graph_edges` паміж кластарамі.

Напрыклад:

```text
mention A father_of mention B
cluster A father_of cluster B
```

Для кожнага graph edge трэба захоўваць evidence:

- які raw record;
- якія mentions;
- які relation_type;
- confidence.

## 17. Фарматы файлаў

### TXT

Патрэбны для арыгінальнага імпарту і архіва.

Не выкарыстоўваць TXT як асноўны фармат працы пасля імпарту.

### JSON

Патрэбны для LLM-адказаў і debug.

Зручны фармат для аднаго parsed record.

### JSONL

Добры фармат для batch-абмену:

```jsonl
{"raw_record_id": 1, "raw_text": "..."}
{"raw_record_id": 2, "raw_text": "..."}
```

І вынік:

```jsonl
{"raw_record_id": 1, "parsed": {...}, "status": "ok"}
{"raw_record_id": 2, "parsed": null, "status": "failed"}
```

### CSV

Пакінуць для экспарту ў Splink або для ручнога аналізу.

Не выкарыстоўваць CSV як галоўнае сховішча.

### PostgreSQL

Галоўнае сховішча ўсіх этапаў.

## 18. Версіянаванне

Трэба версіянаваць:

- prompt;
- JSON schema;
- LLM model;
- нармалізацыйныя правілы;
- гласарыі;
- вынікі LLM parse;
- чалавечыя праўкі.

Калі праз месяц зменіцца prompt, трэба разумець, якія запісы былі апрацаваныя старой версіяй.

## 19. Prompt-стратэгія

Замест вялікай спецыфікацыі трэба зрабіць кароткі стабільны prompt.

Структура prompt:

```text
Ты парсіш адзін гістарычны метрычны запіс.
Не рабі entity resolution.
Вяртай толькі JSON.
Калі дадзеных няма, выкарыстоўвай null.
Калі фрагмент няпэўны і ў тэксце ёсць "?", захавай "?".
Не выдумляй людзей, месцы, імёны.
Выкарыстоўвай толькі ролі са спісу.
Для кожнай асобы і сувязі дадай evidence.

RAW_RECORD:
...

JSON_SCHEMA:
...
```

У prompt трэба ўключыць 3-5 прыкладаў:

- нараджэнне;
- шлюб;
- смерць дзіцяці;
- смерць дарослага;
- запіс з няпэўным фрагментам.

## 20. Паўторны парсінг

Кожны raw record можна перапарсіць:

- тым самым prompt;
- новым prompt;
- іншай мадэллю;
- з дадатковай падказкай чалавека.

Але стары вынік не выдаляць. Ён застаецца ў `llm_parse_attempts`.

## 21. Human-in-the-loop прынцып

Сістэма не павінна аўтаматычна абвяшчаць LLM-вынік праўдай.

Правільная мадэль:

```text
LLM прапануе
код валідуюць
чалавек пацвярджае
толькі approved ідзе далей
```

Гэта асабліва важна для гістарычных дадзеных, дзе адна памылка на раннім этапе можа сапсаваць усю кластарызацыю.

## 22. MVP-план

### MVP 1: імпарт і падзел

- Laravel project.
- PostgreSQL.
- Табліцы `source_documents`, `raw_records`.
- Загрузка `.txt`.
- Аўтаматычны падзел па пустых радках.
- UI для прагляду і ручнога выпраўлення падзелу.

### MVP 2: LLM parse аднаго запісу

- Табліцы `llm_parse_attempts`, `parsed_records`, `parsed_people`, `parsed_relations`.
- JSON schema.
- API-сэрвіс для LLM-запытаў.
- Захаванне request/response.
- Валідацыя JSON.

### MVP 3: Review UI

- Старонка raw record.
- Злева raw text.
- Справа parsed result.
- Рэдагаванне людзей і сувязяў.
- Approve/reject/reparse.

### MVP 4: mentions

- Табліцы `mentions`, `mention_relations`.
- Нармалізацыя імёнаў, месцаў, дат.
- Генерацыя віртуальных бацькоў.
- Экспарт у CSV для Splink.

### MVP 5: Python worker і Splink

- Экспарт mentions у Python.
- Запуск Splink.
- Захаванне clusters і cluster_members.
- UI для прагляду кластараў.

### MVP 6: graph UI

- graph_edges.
- Старонка асобы.
- Бацькі, дзеці, партнёры, усе згадкі.
- Cytoscape.js граф.

## 23. Што перанесці са старога праекта

Варта перанесці:

- гласарыі імёнаў;
- гласарыі прозвішчаў;
- правілы нармалізацыі месцаў;
- ідэю `mention_id`;
- ідэю `ref_father_id`, `ref_mother_id`, `ref_spouse_id`;
- логіку birth year ranges;
- логіку віртуальных бацькоў;
- Splink comparisons як пачатковую базу;
- пасляапрацоўку кластараў, але перапісаць яе модульна.

Не варта пераносіць як ёсць:

- вялікі маналітны `run_clustering.py`;
- залежнасць ад аднаго вялікага `standardized_output.txt`;
- LLM-працэс, які чытае вялікі файл блокамі ўручную;
- HTML як асноўны выхадны фармат.

## 24. Галоўныя рызыкі

### Рызыка 1: LLM выдумляе дадзеныя

Меры:

- strict JSON schema;
- evidence для кожнага поля;
- валідацыя;
- human review.

### Рызыка 2: дрэнны падзел на запісы

Меры:

- асобны UI для split/merge raw records;
- не запускаць LLM parse, пакуль record не пацверджаны або не выглядае дастаткова надзейна.

### Рызыка 3: губляецца арыгінальны тэкст

Меры:

- immutable `source_documents.raw_text`;
- raw values асобна ад normalized values.

### Рызыка 4: цяжка зразумець, чаму сістэма нешта зрабіла

Меры:

- захоўваць prompt version;
- захоўваць request/response;
- захоўваць evidence;
- захоўваць validation errors;
- захоўваць human decisions.

### Рызыка 5: занадта ранняя аўтаматызацыя entity resolution

Меры:

- спачатку зрабіць якасны parsing/review pipeline;
- кластарызацыю падключаць толькі пасля стабільных mentions.

## 25. Найбліжэйшыя канкрэтныя дзеянні

1. Стварыць новы Laravel-праект.
2. Спраектаваць міграцыі для `source_documents` і `raw_records`.
3. Зрабіць імпарт `.txt`.
4. Зрабіць просты splitter па пустых радках.
5. Зрабіць UI для raw records.
6. Напісаць першую JSON schema для LLM-парсінгу.
7. Напісаць prompt version `parse_record_v1`.
8. Зрабіць адзін API-запыт для аднаго raw record.
9. Захаваць request/response у `llm_parse_attempts`.
10. Напісаць JSON validator.
11. Зрабіць review UI.
12. Толькі пасля гэтага пераходзіць да mentions.

## 26. Кароткая фармулёўка архітэктурнага прынцыпу

Кожны гістарычны запіс праходзіць праз сістэму як асобная адзінка працы.

LLM не валодае ўсім файлам і не прымае канчатковых рашэнняў. Ён толькі прапануе структурны JSON для аднаго raw record.

База дадзеных захоўвае ўсе этапы, усе спробы, усе праўкі і ўсе доказы.

Чалавек пацвярджае вынік перад тым, як дадзеныя трапляюць у mentions, кластарызацыю і граф.
