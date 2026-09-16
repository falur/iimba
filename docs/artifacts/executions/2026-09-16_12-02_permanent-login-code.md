---
plan: docs/artifacts/plans/2026-09-16_11-52_permanent-login-code.md
started: 2026-09-16 12:02
finished: 2026-09-16 12:25
status: done
mode: main
current_phase: 4 (все фазы выполнены)
---

# Журнал выполнения: Постоянный код входа для проверяющих аккаунтов

## Фазы
| Фаза | Результат | Проверка | Статус |
|---|---|---|---|
| 1. Дополнить бизнесовые правила | Карточки `auth.md` и `admin.md` описывают целевое поведение | Карточки отвечают на вопросы: кто выдаёт код, что видит человек на каждом шаге входа, что при блокировке и при переборе | выполнена |
| 2. Поле постоянного кода в базе | Код хранится зашифрованным, состояние аккаунта выражено вопросом к модели | `php artisan migrate`; `php artisan test --compact --filter=PermanentLoginCode` | выполнена |
| 3. Вход по постоянному коду | Аккаунт с постоянным кодом проходит вход целиком, обычный вход не задет, перебор останавливается | `php artisan test --compact --filter=LoginByCode` | выполнена |
| 4. Выдача и отзыв кода в административной части | Путь «создать аккаунт → выдать код → войти» проходится через интерфейс | `php artisan test --compact --filter=UserResource`; `pint --format agent app tests`; `composer types:check` | выполнена |

## Запуски
| Время | Исполнитель | Фаза | Результат | Файлы | Проверки |
|---|---|---|---|---|---|
| 2026-09-16 12:05 | основной агент | 1 | completed | `docs/business/auth.md`, `docs/business/admin.md` | Критерий фазы: обе карточки отвечают на вопросы о выдаче кода, о шагах входа, о блокировке и о переборе — passed |
| 2026-09-16 12:10 | основной агент | 2 | completed | `database/migrations/2026_09_16_120327_add_permanent_login_code_to_users_table.php`, `app/Models/User.php`, `database/factories/UserFactory.php`, `tests/Feature/PermanentLoginCodeStorageTest.php` | `php artisan migrate` — passed (миграция применена); `php artisan test --compact --filter=PermanentLoginCode` — passed (5 тестов, 12 утверждений) |
| 2026-09-16 12:22 | основной агент | 3 | completed | `config/auth.php`, `app/Enums/LoginCodeVerificationStatus.php`, `app/Actions/Auth/RequestLoginCode.php`, `app/Actions/Auth/VerifyLoginCode.php`, `app/Livewire/Auth/Login.php`, `tests/Feature/LoginByCodeTest.php` | `php artisan test --compact --filter=LoginByCode` — passed (26 тестов, 136 утверждений) |
| 2026-09-16 12:40 | основной агент | 4 | completed | `app/Actions/Auth/IssuePermanentLoginCode.php`, `app/Actions/Auth/RevokePermanentLoginCode.php`, `app/Filament/Resources/Users/Schemas/UserForm.php`, `app/Filament/Resources/Users/Pages/EditUser.php`, `tests/Feature/UserResourceTest.php` | `php artisan test --compact --filter=UserResource` — passed (24 теста, 142 утверждения); `vendor/bin/pint --format agent app tests` — passed; `composer types:check` — passed (No errors) |

## Решения и блокеры

- 2026-09-16 12:02 — Режим выполнения `main` задан настройкой `plan-execute.mode: main` в `docs/settings.yaml`; в вызове режим не указан.
- 2026-09-16 12:02 — Место выполнения: новая ветка `permanent-login-code` от `main` по выбору пользователя.
- 2026-09-16 12:12 — Фабрика `UserFactory` получила явные значения новых полей в `definition()`: без них несохранённая модель отдаёт `null` вместо `false`, и состояние аккаунта в тестах читалось бы неопределённо.
- 2026-09-16 12:35 — Поле кода в карточке заполняется `formatStateUsing` из записи: колонка скрыта от сериализации, а Filament заполняет форму через `attributesToArray()`, поэтому скрытый атрибут в форму сам не попадает.
- 2026-09-16 12:38 — Проверка «администратор без права изменения действий не видит» выражена отказом в доступе к самой карточке: страница редактирования Filament закрыта тем же правом `update`, поэтому без него не видно ни карточки, ни её действий.

## Изменения в документации

- `docs/business/auth.md` — новый раздел «Постоянный код входа».
- `docs/business/admin.md` — выдача, перевыпуск, отзыв и показ кода в разделе «Пользователи».

## Финальная проверка

Полный обязательный набор проекта — `docker compose exec -T app composer qa` (Pint, PHPStan, Pest,
`composer validate --strict`, `composer audit --locked`). Цепочка composer прерывается на первом
ненулевом коде возврата, поэтому дошедший до конца прогон означает, что прошли все шаги.

| Команда | Результат |
|---|---|
| `composer qa` → `lint:check` (Pint) | passed |
| `composer qa` → `types:check` (PHPStan, уровень max) | passed, ошибок нет |
| `composer qa` → `php artisan test` | passed: 730 тестов, 2556 утверждений, 562 с |
| `composer qa` → `composer validate --strict` | passed: `./composer.json is valid` |
| `composer qa` → `composer audit --locked` | passed: уязвимостей не найдено |

Отдельно до полного прогона: `vendor/bin/pint --format agent app tests` — passed;
`composer types:check` — `No errors`.
