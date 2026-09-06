---
date: 2026-09-06 00:00
status: done
---

# Just do it: класс команды в расписании и именованные аргументы

## Запрос
1. `Schedule::command('chat-models:sync')` — запретить строковую сигнатуру, использовать имя класса Action.
   Добавить правило в `docs/rules.md` и написать правило PHPStan.
2. Вызовы функций и методов: если аргументов больше одного — все делать именованными.
   Добавить правило в `docs/rules.md` и написать правило PHPStan.

## Учтённый контекст
- `docs/rules.md` — действующие правила, куда добавляются новые.
- `phpstan.neon` — регистрация правил анализа.
- `app/Support/PHPStan/` — существующие правила проекта как образец.
- `tests/Feature/MassAssignmentRulesTest.php`, `tests/Fixtures/PHPStan/` — образец проверки правил анализа.
- `routes/console.php` — расписание со строковыми сигнатурами.
- `vendor/lorisleiva/laravel-actions/src/DesignPatterns/CommandDesignPattern.php` — пакет распознаёт
  кадр `Schedule::command` и подставляет `CommandDecorator`, поэтому имя класса Action работает как команда.

## Что сделано
| # | Действие или файл | Результат |
|---|-------------------|-----------|
| 1 | `app/Support/PHPStan/ScheduleCommandClassRule.php` | Новое правило: первым аргументом `Schedule::command()` и `$schedule->command()` должно быть `::class`. Идентификатор ошибки `iimba.scheduleCommandClass` |
| 2 | `app/Support/PHPStan/NamedArgumentsRule.php` | Новое правило: вызов с двумя и более аргументами именует все. Пропускает распаковку `...$args`, вызовы с вариативным параметром, неизвестные сигнатуры и каталоги `database/migrations`, `database/updates`. Идентификатор `iimba.namedArguments` |
| 3 | `phpstan.neon` | Оба правила зарегистрированы в `services` |
| 4 | `routes/console.php` | `Schedule::command(SyncChatModels::class)` и `Schedule::command(CloseExpiredHolds::class)` вместо строк |
| 5 | 35 файлов `app/`, `config/`, `routes/`, `bootstrap/` | Именованы 1071 аргумент в 466 вызовах. Правило применено и к `config/` по решению пользователя: `env(key: 'DB_HOST', default: '127.0.0.1')` |
| 6 | 28 вызовов `where()` | Оператор указан явно: `where(column: 'email', operator: '=', value: $email)` вместо подстановки значения вторым аргументом |
| 7 | `docs/rules.md` | В «Actions» — требование задавать команду расписания классом; в «Стиль кода» — три правила об именованных аргументах, исключениях и явном операторе `where()` |
| 8 | `tests/Fixtures/PHPStan/ScheduleCommandFixture.php`, `NamedArgumentsFixture.php` | Фикстуры с запрещёнными и разрешёнными случаями |
| 9 | `tests/Feature/ScheduleCommandRuleTest.php`, `NamedArgumentsRuleTest.php` | По два теста на правило: что помечается и что не трогается |
| 10 | `tests/Pest.php`, `tests/Feature/MassAssignmentRulesTest.php` | Помощники анализа фикстур `analysePHPStanFixture()` и `phpstanFixtureLineOf()` вынесены в общие; отчёт PHPStan по фикстуре кэшируется между тестами |

## Проверки
| Команда или сценарий | Результат | Заметки |
|----------------------|-----------|---------|
| `composer test` (Pint + PHPStan + Pest) | ✓ | 231 тест, 892 утверждения |
| `vendor/bin/phpstan analyse` | ✓ | 0 ошибок; до правки — 466 нарушений новых правил |
| `vendor/bin/pint --format agent` | ✓ | passed |
| `php artisan schedule:list` | ✓ | `0 4 * * * php artisan chat-models:sync`, `*/5 * * * * php artisan billing:close-expired-holds` — расписание по классам даёт те же команды |
| `php artisan test --group=static-analysis` | ✓ | 6 тестов правил анализа |

## Осталось
Ничего.
