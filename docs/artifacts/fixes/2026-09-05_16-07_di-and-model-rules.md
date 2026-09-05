---
date: 2026-09-05 16:07
source: text — привести существующий код под новые разделы docs/rules.md
status: done
---

# Фикс: внедрение зависимостей, чистые модели, правила валидации в DTO

## Контекст

Вход — текстовая задача: привести код под разделы `docs/rules.md`, добавленные в этой же сессии
(«Зависимости», «Actions», «Модели», «Валидация»). Учтены `docs/rules.md`, `docs/arch.md`
и бизнес-карточка `docs/business/auth.md`; каталог `docs/references.md` пуст — эталонов ещё нет.

Два решения приняты пользователем по ходу работы:

- предикаты состояния (`isBlocked`, `hasCompletedProfile`, `isAdministrator`) остаются на модели —
  они читают её собственные поля и связи;
- `canAccessPanel()` — логика доступа, из модели убрана; решение принимает middleware панели.

## Что изменено

| # | Файл | Что изменено | Зачем |
|---|------|--------------|-------|
| 1 | `app/Actions/Auth/BlockUser.php`, `UnblockUser.php`, `ClearUserPassword.php`, `CompleteProfile.php` | Фасад `Log` заменён на внедрённый `LoggerInterface` | Запрет фасадов в прикладном коде |
| 2 | `app/Actions/Auth/RequestLoginCode.php` | `RateLimiter`, `Hasher`, `Mailer`, `LoggerInterface` через конструктор | То же |
| 3 | `app/Actions/Auth/VerifyLoginCode.php` | `StatefulGuard`, `Session`, `Hasher`, `LoggerInterface` через конструктор; `session()` убран | То же |
| 4 | `app/Providers/AppServiceProvider.php` | Биндинг `StatefulGuard` на guard по умолчанию | Контейнер этот контракт сам не разрешает, а вход и выход нужны в Actions и middleware |
| 5 | `app/Livewire/Auth/Login.php` | `Guard`, `Session`, `Request` приходят в `boot()`; Actions — параметрами методов-действий; `::run()` убран | Запрет статических вызовов Action и фасадов |
| 6 | `app/Livewire/Auth/Profile.php`, `app/Livewire/Home.php` | `Guard` через `boot()`/`mount()`, `CompleteProfile` параметром `save()` | То же |
| 7 | `app/Filament/Resources/Users/Tables/UsersTable.php` | Actions и `Guard` — параметрами замыканий действий | То же |
| 8 | `app/Filament/Resources/Users/Schemas/UserForm.php`, `Roles/Schemas/RoleForm.php` | `Guard` прокинут в замыкания и приватные методы вместо `Auth::user()` | То же |
| 9 | `app/Filament/Resources/Users/Pages/CreateUser.php`, `EditUser.php` | `LoggerInterface` и `Guard` приходят в `boot()` | У страницы Filament конструктора нет |
| 10 | `app/Http/Middleware/TerminateBlockedSession.php`, `RequireCompleteProfile.php` | `Guard`/`StatefulGuard` через конструктор | Запрет фасадов |
| 11 | `app/Http/Controllers/Auth/LogoutController.php` | `StatefulGuard` через конструктор | То же |
| 12 | `app/Http/Middleware/AuthenticatePanel.php` (новый) | Решение о доступе в панель и запись отказа в журнал | Логика ушла из модели, для журнала нужны `LoggerInterface` и `Request` |
| 13 | `app/Providers/Filament/AdminPanelProvider.php` | `authMiddleware` указывает на `AuthenticatePanel` | Подключение нового middleware вместо штатного |
| 14 | `app/Models/User.php` | Убраны `canAccessPanel()`, `logPanelDenial()`, контракт `FilamentUser`, фасад `Log` | Модель описывает запись и своё состояние, решений о доступе не принимает |
| 15 | `app/Data/Auth/LoginCodeRequestData.php`, `LoginCodeVerificationRequestData.php`, `ProfileData.php` | Атрибуты валидации `spatie/laravel-data` и `attributes()`; `requestSource` помечен `#[WithoutValidation]` | Правила валидации живут в DTO |
| 16 | `tests/Feature/BlockedAccessTest.php` | `BlockUser::run()` → получение Action из контейнера и `handle()` | Статических вызовов Action больше нет |
| 17 | `tests/Feature/PanelAccessTest.php` | Проверки `canAccessPanel()` переведены на HTTP-запросы к `/admin` и `/admin/users` | Метод удалён, доступ теперь решает middleware |
| 18 | `tests/Feature/ProfileStepTest.php` | `new RequireCompleteProfile` → получение middleware из контейнера | У middleware появилась зависимость в конструкторе |
| 19 | `tests/Feature/UserResourceTest.php` | Проверка `canAccessPanel()` заменена проверкой права `admin.access` | Метод удалён; суть теста — снятие пароля |
| 20 | `docs/rules.md` | Уточнение: в тестах Action допустимо получать из контейнера | Правило запрещало статический вызов везде, а тестам нужен способ вызвать Action |
| 21 | `docs/rules.md` | Раздел «Логи и приватность» дополнен уровнями записи и запретом логировать любое успешное действие, включая административное | Журнал был забит рутиной уровня `info` |
| 22 | `app/Actions/Auth/RequestLoginCode.php`, `VerifyLoginCode.php`, `CompleteProfile.php` | Убраны записи о запросе кода, входе, создании аккаунта, заполнении профиля и исчерпании попыток; у двух Actions отпала зависимость от журнала | Рутинный ход сценария и ошибка пользователя журналом не фиксируются |
| 23 | `app/Actions/Auth/BlockUser.php`, `UnblockUser.php`, `ClearUserPassword.php` | Убраны записи об административных действиях вместе с зависимостью от журнала | Администратор в проекте один и себя не проверяет |
| 24 | `app/Filament/Resources/Users/Pages/CreateUser.php`, `EditUser.php` | Удалены `boot()`, `afterCreate()`, `beforeSave()`, `afterSave()`, `currentRoleIds()` и `->after()` у удаления — они существовали только ради журнала | То же |
| 25 | `docs/rules.md` | Из предусловий Action убраны лимиты частоты; добавлен пункт, что защита канала живёт на точке входа | Лимит не портит данные, а бережёт внешний ресурс — это забота входа |
| 26 | `app/Actions/Auth/RequestLoginCode.php` | Убраны `RateLimiter` и обе проверки частоты; `handle()` возвращает `void` | Лимиты переехали в точку входа |
| 27 | `app/Livewire/Auth/Login.php` | Лимиты по адресу и по источнику считает компонент через внедрённый `RateLimiter`; значения читаются из конфига внедрённым `Config` | Точка входа отвечает за частоту обращений |
| 28 | `config/auth.php` | Секция `login_code`: интервал повтора и часовой лимит источника | Числа настраиваются без правки кода |
| 29 | `app/Data/Auth/LoginCodeIssueResultData.php`, `app/Enums/LoginCodeIssueStatus.php` | Удалены | Статусы `TooSoon` и `SourceLimited` потеряли смысл: решение принимает компонент |
| 30 | `.ai/guidelines/foundation.blade.php`, `php/core`, `laravel/core`, `livewire/core`, `pint/core`, `pest/core`, `deployments/core` | Переопределены встроенные гайдлайны Boost там, где они расходились с правилами проекта | Сгенерированный блок в `CLAUDE.md` и `AGENTS.md` больше не спорит с `docs/rules.md` |
| 31 | `.env`, `.env.example` | `BOOST_RULES_ENABLED=false` | Отключает секцию про `.ai/rules` и инструмент `record-rule`, которых в проекте нет |
| 32 | `CLAUDE.md`, `AGENTS.md` | Перегенерированы командой `boost:update` | Применение переопределений |
| 33 | `docs/rules.md` | Убрана оговорка про array shape в `CLAUDE.md` | Конфликт устранён в источнике, оговорка больше не нужна |
| 34 | `.mcp.json` | Команда MCP-сервера переведена на `docker compose exec -T app php artisan boost:mcp` | На хосте PHP 8.4, проекту нужен 8.5: `platform_check.php` убивал сервер, отсюда `CONNECTION_CLOSED` |
| 35 | `AGENTS.md` | Записано, как запускается MCP и что проверить после `boost:install` | Чтобы конфиг снова не откатился на хостовый `php` |

## Тесты и проверки

| Команда | Результат | Заметки |
|---------|-----------|---------|
| `vendor/bin/pint --format agent app tests` | ✓ | Один автофикс: неиспользуемый импорт в `UserResourceTest` |
| `composer types:check` | ✓ | PHPStan `max`, ошибок нет. По ходу убран недостижимый `return` в `AuthenticatePanel` |
| `composer test` | ✓ | 105 тестов, 371 утверждение; повторён после каждой чистки журнала |

## Открытые вопросы

- В `PanelAccessTest` тесты «обладатель системной роли попадает в панель» и «аккаунт с паролем
  без роли и права в панель не попадает» после перевода на HTTP близки по смыслу к тестам «вход
  в панель открыт администратору» и «вход в панель закрыт для аккаунта без права». Чтобы они не
  дублировали друг друга, первые два проверяют вложенный адрес `/admin/users`, вторые — `/admin`.
  Объединение потребовало бы удаления тестов, а это отдельное согласование.
- `app/Providers/AppServiceProvider.php` и `HorizonServiceProvider.php` продолжают использовать
  фасады `Date`, `DB`, `Gate` и хелпер `app()`: правила разрешают это в сервис-провайдерах.
- Валидация ввода в Livewire по-прежнему описана атрибутами `#[Validate]` компонентов, в Filament —
  правилами схемы поля. Правила DTO дублируют их по смыслу; при расхождении верным считается DTO.
