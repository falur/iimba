---
plan: docs/artifacts/plans/2026-09-20_13-09_social-login-vk-yandex.md
started: 2026-09-20 13:22
status: done
mode: main
current_phase: —
finished: 2026-09-20 14:19
---

# Журнал выполнения: Быстрый вход через ВКонтакте и Яндекс

Режим `main`, источник — `plan-execute.mode: main` в `docs/settings.yaml`. Делегация фаз
и проверок субагентам запрещена.

Стратегия тестов — `phase_tests_final_checks`: тесты пишутся в фазе, фаза запускает только
свои тесты, полный набор и статический анализ идут один раз в финале.

Место выполнения — текущая ветка `иимба.рф-work-3` в этом worktree (выбор пользователя).

## Фазы
| Фаза | Результат | Проверка | Статус |
|---|---|---|---|
| 1. Дополнить бизнесовые правила и архитектуру | Карточка, архитектура и правила описывают целевое поведение | Критерий: документы описывают все исходы таблицы целевого алгоритма | выполнена |
| 2. Зависимости, настройки и хранение привязки | Миграция применяется, привязка создаётся и читается, драйверы разрешаются | `pest tests/Feature/SocialAccountStorageTest.php` | выполнена |
| 3. Обращение к провайдеру и операция входа | Операция входит, привязывает или заводит аккаунт, каждый отказ даёт свой статус | `pest tests/Feature/SocialLoginTest.php` | выполнена |
| 4. Точки входа и страница входа | Сквозной сценарий от кнопки до разделов или шага профиля | `pest tests/Feature/SocialLoginRoutesTest.php` | выполнена |

## Запуски
| Время | Исполнитель | Фаза | Результат | Файлы | Проверки |
|---|---|---|---|---|---|
| 13:30 | основной агент | 1 | completed | `docs/business/auth.md`, `docs/arch.md`, `docs/rules.md` | критерий фазы — passed |
| 13:48 | основной агент | 2 | completed | `composer.json`, `composer.lock`, `boost.json`, `app/Enums/SocialProvider.php`, `app/Models/SocialAccount.php`, `app/Models/User.php`, `app/Providers/AppServiceProvider.php`, `database/migrations/2026_09_20_133939_create_social_accounts_table.php`, `database/factories/SocialAccountFactory.php`, `config/services.php`, `config/auth.php`, `.env.example`, `tests/Feature/SocialAccountStorageTest.php` | `pest tests/Feature/SocialAccountStorageTest.php` — 7 passed; `php artisan migrate` — DONE |
| 13:56 | основной агент | 3 | completed | `app/Integrations/Contracts/SocialIdentityProvider.php`, `app/Integrations/Socialite/SocialiteIdentityProvider.php`, `app/Data/Auth/SocialIdentityData.php`, `app/Data/Auth/SocialIdentityResultData.php`, `app/Data/Auth/SocialLoginResultData.php`, `app/Enums/SocialLoginStatus.php`, `app/Actions/Auth/BuildSocialConsentUrl.php`, `app/Actions/Auth/AuthenticateWithSocialAccount.php`, `app/Providers/AppServiceProvider.php`, `tests/Fixtures/FakeSocialIdentityProvider.php`, `tests/Pest.php`, `tests/Feature/SocialLoginTest.php` | `pest tests/Feature/SocialLoginTest.php` — 12 passed |
| 14:02 | основной агент | 4 | completed | `app/Http/Controllers/Auth/SocialRedirectController.php`, `app/Http/Controllers/Auth/SocialCallbackController.php`, `routes/web.php`, `app/Livewire/Auth/Login.php`, `resources/views/livewire/auth/login.blade.php`, `docs/deploy.md`, `tests/Feature/SocialLoginRoutesTest.php` | `pest tests/Feature/SocialLoginRoutesTest.php` — 18 passed |
| 14:19 | основной агент | финал | passed | `app/Livewire/Auth/Login.php`, `tests/Feature/NavigationLinksTest.php` | `make qa` — Pint 551 files PASS, PHPStan max «No errors», Pest 1105 passed (4025 assertions), `composer validate --strict` valid, `composer audit --locked` без уязвимостей |

## Решения и блокеры

- 13:22 — worktree создан пустым: не было ни `.env`, ни `vendor`, ни поднятого стека Docker.
  Окружение подготовлено основным агентом: `.env` из `.env.example` с собственным именем проекта
  `iimba-work-3` и непересекающимися портами, затем `make init`. Кода это не касается.
- 13:48 — отклонение от плана в фазе 2: таймаут обращения к провайдеру оставлен рядом
  с учётными данными в `config/services.php` (`guzzle.timeout`), а не в разделе `social_login`
  файла `config/auth.php`, как написано в плане. Причина: Socialite читает таймаут сам именно
  оттуда, а вынос настройки в `config/auth.php` потребовал бы либо второго чтения той же
  переменной окружения, либо вызова `setHttpClient()` на контракте `Provider`, который такого
  метода не объявляет. Значение прежнее — 15 секунд из `SOCIAL_LOGIN_TIMEOUT`; в `social_login`
  остался предел частоты, и там же записано, где живёт таймаут.
- 13:48 — `composer require` выполнил `post-update-cmd` и обновил `boost.json` вместе
  с блоками Laravel Boost: в проект приехал скил `socialite-development`
  (`.claude/skills`, `.agents/skills`, `.cursor/skills`). Это штатное следствие новой зависимости.
- 13:56 — уточнение плана в фазе 3: кроме перечисленных планом `SocialIdentityData`,
  `SocialLoginResultData` и `SocialLoginStatus` заведён `App\Data\Auth\SocialIdentityResultData` —
  возврат контракта, который несёт либо личность, либо причину отказа. План требует выражать
  недоступность провайдера и неразобранный ответ состоянием, а не исключением, и это та же форма,
  что у `PaymentCreationResultData` и `RefundCreationResultData`. Отказ человека в окне провайдера
  разбирает слой интеграций: он приходит параметром возврата, а не ошибкой обмена.

## Изменения в документации

- `docs/business/auth.md` — раздел «Вход через ВКонтакте и Яндекс» со всеми исходами возврата,
  правилом привязки по адресу почты, отказом заблокированному аккаунту и обязательным шагом
  профиля; в «Учётных записях» уточнено, что аккаунт заводит и вход через соцсеть.
- `docs/arch.md` — контракт `SocialIdentityProvider` в слое интеграций и в дереве каталогов,
  поток «Вход через соцсеть» рядом с входом по коду, строки VK ID и Яндекс OAuth в таблице
  внешних интеграций, привязки соцсетей в таблице владения данными, модель `SocialAccount`
  и обновлённое «Текущее состояние».
- `docs/rules.md` — к исключениям `wire:navigate` добавлен маршрут приложения, отвечающий
  переадресацией на чужой домен.
- `docs/deploy.md` — раздел «2026-09-20 — быстрый вход через ВКонтакте и Яндекс» в «Ручных шагах
  по версиям»: заведение приложений в кабинетах провайдеров, адреса возврата, секреты
  в `shared/.env` и проверка после выката.
- `.env.example` — учётные данные и адреса возврата обоих провайдеров, таймаут обращения
  и предел частоты.

## Финальная проверка

Команда: `make qa` — Pint, PHPStan уровня max, весь Pest, `composer validate --strict`
и `composer audit --locked`.

| Проверка | Результат |
|---|---|
| Pint (`pint --parallel --test`) | PASS, 551 файл |
| PHPStan уровня max | `[OK] No errors` |
| Pest (`php artisan test --parallel`) | 1105 passed, 4025 assertions, 385.84s |
| `composer validate --strict` | `./composer.json is valid` |
| `composer audit --locked` | `No security vulnerability advisories found` |

Прогон потребовал двух исправлений, оба — по причине самого изменения, без ослабления проверок:

1. PHPStan, правило `iimba.namedArguments`: вызов `view()` с данными в `App\Livewire\Auth\Login`
   передавал два аргумента позиционно. Исправлено на `view(view: …, data: …)` — форму,
   принятую в остальных Livewire-компонентах проекта.
2. Pest, `tests/Feature/NavigationLinksTest.php`: тест требует `wire:navigate` у каждой ссылки
   на маршрут приложения, а фаза 1 добавила в `docs/rules.md` новое исключение — маршрут,
   отвечающий переадресацией на чужой домен. Тест научен этому исключению точечно: пропускается
   только ссылка на `auth.social.redirect`, прочие проверяются как раньше.

Незакоммиченным остаётся всё изменение целиком: коммитов эта работа не делала.
