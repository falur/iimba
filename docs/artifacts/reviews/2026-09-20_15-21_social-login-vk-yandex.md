---
target: незакоммиченные изменения рабочего дерева (git diff HEAD) — быстрый вход через ВКонтакте и Яндекс
plan: docs/artifacts/plans/2026-09-20_13-09_social-login-vk-yandex.md
execution: main
score: 100
status: reviewed
result: clean
date: 2026-09-20 15:21
checks:
  - name: correctness
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, режим always
  - name: architecture
    model: claude-opus-5[1m]
    status: completed
    reason: заведён новый контракт слоя интеграций и две новые точки входа
  - name: rules
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, режим always
  - name: references
    model: claude-opus-5[1m]
    status: skipped
    reason: docs/references.md карточек не содержит, REFERENCE_FILES пуст
  - name: business
    model: claude-opus-5[1m]
    status: completed
    reason: изменено пользовательское поведение входа, применима docs/business/auth.md
  - name: plan_alignment
    model: claude-opus-5[1m]
    status: completed
    reason: план указан пользователем в вызове
  - name: code_quality
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, режим always
  - name: tests
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, режим always
  - name: security
    model: claude-opus-5[1m]
    status: completed
    reason: изменения затрагивают аутентификацию, внешний ввод и секреты провайдеров
  - name: performance
    model: claude-opus-5[1m]
    status: completed
    reason: добавлены запросы к базе на пути входа
  - name: frontend
    model: claude-opus-5[1m]
    status: completed
    reason: изменена разметка страницы входа
  - name: api
    model: claude-opus-5[1m]
    status: completed
    reason: добавлены два маршрута с контрактом ответа
  - name: database
    model: claude-opus-5[1m]
    status: completed
    reason: добавлены миграция, таблица и модель
  - name: documentation
    model: claude-opus-5[1m]
    status: completed
    reason: изменены пользовательское поведение, настройки и шаги выката
  - name: previous_reviews
    model: claude-opus-5[1m]
    status: skipped
    reason: цель — локальные незакоммиченные изменения, удалённых обсуждений у неё нет
---

# Ревью: быстрый вход через ВКонтакте и Яндекс

## Оценка

**100/100.** Подтверждённых находок нет. Три замечания прошлого круга закрыты по существу:
сбой провайдера отделён от отказа человека по коду параметра возврата и пишется в журнал,
кнопки провайдеров получили поправки тёмной темы наравне с соседними серыми кнопками,
а настоящая реализация контракта закрыта отдельным тестом на подменённой фабрике Socialite.
Набор тестов вехи прогнан целиком: 47 тестов, 185 утверждений — все зелёные.

## Покрытие

- **Execution:** main
- **Completed:** correctness, architecture, rules, business, plan_alignment, code_quality, tests, security, performance, frontend, api, database, documentation — все текущей моделью `claude-opus-5[1m]`
- **Skipped:** references — в `docs/references.md` карточек нет; previous_reviews — цель локальная, удалённых обсуждений нет
- **Warnings:** нет
- **Frontend:** UI/UX проверены по коду; браузерная проверка не выполнялась
- **Previous reviews:** недоступны — цель не является PR/MR

## Проблемы сверки с планом

Расхождений нет. Все четыре фазы выполнены, включая перечень сценариев раздела «Тесты
и проверки»: каждый из девяти исходов таблицы целевого алгоритма закрыт тестом и на уровне
операции входа, и на уровне маршрута. Состав зависимостей совпадает с принятыми решениями —
`laravel/socialite` 5.31.0, `socialiteproviders/manager` 4.10.0, `socialiteproviders/vkid` 5.1.0,
`socialiteproviders/yandex` 4.2.0, плюс их собственные зависимости; посторонних изменений
в `composer.lock` нет.

## Проблемы бизнес-логики

Нарушений `docs/business/auth.md` нет: привязка по совпадению адреса сохраняет прежний аккаунт
с балансом и историей, имя человека соцсеть не переписывает, профиль без подтверждённого адреса
почты входа не даёт, заблокированный аккаунт не входит ни по привязке, ни по совпадению адреса,
а шаг профиля остаётся обязательным для нового аккаунта.

## Проблемы в коде

Подтверждённых проблем нет.

## Отклонено

- **Кнопка провайдера показывается по одному `client_id`, без проверки `client_secret`**
  (frontend). `app/Livewire/Auth/Login.php:203` смотрит только на `services.<провайдер>.client_id`,
  поэтому наполовину заполненные учётные данные оставят на странице кнопку, которая доведёт
  человека до отказа «Не удалось войти через …». Сценарий достижим только ошибкой того, кто
  заполняет `shared/.env`, шаг выката требует оба значения, а сам отказ сразу пишется в журнал
  записью `error` — то есть заявляет о себе владельцу. Практического ущерба нет.
- **Массив в параметре `error` адреса возврата даёт 400 вместо объяснения** (correctness).
  `SocialiteIdentityProvider::identity()` читает `error` через `InputBag::getString()`, а тот
  на нескалярном значении бросает `BadRequestException`. Ни VK ID, ни Яндекс такого возврата
  не присылают: адрес нужно составить вручную, и единственный итог — страница 400 у того,
  кто его составил.
- **Завершение входа продублировано из `VerifyLoginCode`** (code_quality). Восемь строк отметки
  адреса, времени входа, выдачи сессии и её обновления повторены в
  `AuthenticateWithSocialAccount::login()`. Дублирование прямо предусмотрено планом («делаются
  так же, как в `VerifyLoginCode`»), оба пути закрыты тестами, и дефекта в текущем коде нет.
- **Реализация контракта читает текущий запрос** (architecture). `SocialiteIdentityProvider`
  принимает `Illuminate\Http\Request` конструктором. Этого требует сам протокол согласия —
  возврат провайдера приходит параметрами адреса, — и запрос спрятан за контрактом: слой
  по-прежнему ничего не знает ни о моделях, ни об интерфейсе.
- **Путь адреса возврата в `config/services.php` повторяет путь маршрута** (documentation).
  Значения `/auth/vkid/callback` и `/auth/yandex/callback` заданы и маршрутом, и настройкой.
  Сейчас они совпадают; расхождение появилось бы только после будущего переименования маршрута,
  а находка про будущее находкой не является.
- **Настоящий `consentUrl()` не покрыт тестом** (tests). Метод целиком делегирует Socialite
  одной строкой, а разрешение драйвера по значению перечисления проверяет
  `tests/Feature/SocialAccountStorageTest.php:73`. Регрессии, которую этот тест поймал бы,
  назвать нельзя.
- **Находки, отклонённые прошлым ревью, остаются отклонёнными**: работающий без учётных данных
  маршрут перенаправления, гонка двух одновременных первых входов на один адрес, таймаут
  в `config/services.php` вместо `config/auth.php`, отметка подтверждения адреса при входе
  по привязке, один ключ состояния запроса на обоих провайдеров и отсутствие теста на аккаунт
  из профиля без имени. Нового доказательства ни по одной из них не появилось.
