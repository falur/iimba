---
date: 2026-09-06 15:33
source: text — «Добавь в правила что во всех DTO — spatie/laravel-data мы используем только camelCase. Для Enum мы используем такой вид Available = 'available': для значений snake_case, а для ключей PascalCase. И создай phpstan правила для этого»
status: done
---

# Фикс: правила именования DTO и перечислений с проверкой статическим анализом

## Контекст

На вход пришло текстовое требование: закрепить в правилах проекта camelCase для свойств
Data-объектов `spatie/laravel-data` и пару «ключ PascalCase — значение snake_case» для перечислений,
а затем подкрепить оба запретами статического анализа.

Учтены `docs/rules.md` (разделы «Типизация», «Стиль кода», «База данных», действующие правила
`app/Support/PHPStan`) и `docs/arch.md` (слой `app/Data` — контракты между слоями, `app/Enums`).
`docs/references.md` карточек пока не содержит, поэтому эталоном формы правила служили существующие
`NamedArgumentsRule` и `ScheduleCommandClassRule` вместе с их фикстурами и тестами.

Проверка проекта перед правкой: все 17 Data-объектов уже в camelCase; из 11 строковых перечислений
10 уже в snake_case, выбивался только `App\Enums\Permission` со значениями вида `users.viewAny`.
Строковых литералов прав вне перечня в коде нет — значения берутся только через кейсы, поэтому
переименование ограничено самим перечнем и записями в базе. Пользователь выбрал единое правило
без исключений: значение — snake_case, точка разделяет сегменты составного имени, каждый сегмент
тоже snake_case (`chat_models.view_any`).

## Что изменено

| # | Файл | Что изменено | Зачем |
|---|------|--------------|-------|
| 1 | `docs/rules.md` | В «Стиль кода» строка «Ключи enum пиши в TitleCase» заменена двумя правилами: camelCase свойств Data-объектов и пара «ключ PascalCase — значение snake_case» с точкой-разделителем; у обоих указаны файл правила и идентификатор ошибки | Правила проекта — единственный владелец требований; прежняя формулировка не покрывала ни значения перечислений, ни имена полей DTO |
| 2 | `app/Support/PHPStan/DataPropertyNamingRule.php` | Новое правило: свойства классов, реализующих `Spatie\LaravelData\Contracts\BaseData`, обязаны быть в camelCase; идентификатор `iimba.dataPropertyNaming` | Имя свойства DTO — имя поля контракта между слоями; разнобой форм заставлял бы переводить имена на границе |
| 3 | `app/Support/PHPStan/EnumCaseNamingRule.php` | Новое правило: ключ кейса в PascalCase, строковое значение в snake_case с точкой как разделителем сегментов; числовые значения не проверяются; идентификатор `iimba.enumCaseNaming` | Ключ читается кодом, значение уходит в базу и во внешние контракты — смешение форм заставляет помнить, у какого перечня какая запись |
| 4 | `phpstan.neon` | Оба правила зарегистрированы в `services` с тегом `phpstan.rules.rule` | Без регистрации правило не применяется |
| 5 | `app/Enums/Permission.php` | Пять значений приведены к общей форме: `users.viewAny` → `users.view_any`, то же для `chat_models`, `chats`, `balance_operations`, `roles` | Единое правило без исключений: перечень прав подчиняется ему наравне с остальными |
| 6 | `database/updates/2026_09_06_152921_rename_permissions_to_snake_case.php` | Новая update-миграция переименовывает те же пять прав в `permissions.name` и сбрасывает кэш `PermissionRegistrar`; карта имён зашита строками, `down()` переименовывает обратно | Имена прав живут в базе: без миграции развёрнутое приложение потеряло бы доступ по этим правам |
| 7 | `tests/Fixtures/PHPStan/DataPropertyNamingFixture.php`, `PlainPropertyNamingFixture.php`, `EnumCaseNamingFixture.php`, `EnumCaseIntFixture.php` | Фикстуры с нарушающими и допустимыми случаями для обоих правил | Правила проверяются так же, как их применяет проект, — анализом файла-фикстуры вне анализируемых путей |
| 8 | `tests/Feature/DataPropertyNamingRuleTest.php`, `tests/Feature/EnumCaseNamingRuleTest.php` | Шесть тестов: нарушения помечаются на ожидаемых строках, допустимые имена не трогаются, обычный класс правилом DTO не проверяется, числовые значения перечисления не проверяются | Новое правило анализа само нуждается в проверке: без неё регресс в регулярном выражении остался бы незамеченным |
| 9 | `tests/Feature/DeploymentDataTest.php` | Добавлен тест: право, заведённое в старой форме имени, после `up()` новой update-миграции получает новое имя, а старое исчезает | Переименование данных — поведение, а не форма кода |

## Тесты и проверки

| Команда | Результат | Заметки |
|---------|-----------|---------|
| `docker compose exec -T app vendor/bin/pint --format agent app tests database` | ✓ | passed |
| `docker compose exec -T app composer types:check` | ✓ | No errors, уровень `max`, 172 файла |
| `docker compose exec -T app php artisan test --compact tests/Feature/DataPropertyNamingRuleTest.php tests/Feature/EnumCaseNamingRuleTest.php` | ✓ | 6 passed |
| `docker compose exec -T app php artisan test --compact tests/Feature/DeploymentDataTest.php` | ✓ | 8 passed |
| `docker compose exec -T app composer test` | ✓ | Pint, PHPStan и 238 тестов (900 утверждений) |

## Открытые вопросы

Локальная и развёрнутая базы держат старые имена прав, пока не выполнено `php artisan update:migrate`
(`make artisan ARGS="update:migrate"`). До этого проверки доступа по пяти переименованным правам
не находят записи, и разделы административной части закрываются.
