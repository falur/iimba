---
target: незакоммиченные изменения рабочего дерева (git diff HEAD + новые файлы) — установка приложения на устройство (PWA)
plan: docs/artifacts/plans/2026-09-21_09-16_pwa-installable-app.md
execution: main
score: 96
status: reviewed
result: changes-required
date: 2026-09-21 20:07
checks:
  - name: correctness
    model: current
    status: completed
    reason: базовая проверка, mode always
  - name: architecture
    model: current
    status: completed
    reason: изменилась граница доставки статики и добавлен слой перехвата запросов в браузере
  - name: rules
    model: current
    status: completed
    reason: базовая проверка, mode always
  - name: references
    model: current
    status: skipped
    reason: в плане `sources.references: []`, применимых карточек нет
  - name: business
    model: current
    status: completed
    reason: изменено пользовательское поведение, применимы docs/business/about.md и docs/business/telegram.md
  - name: plan_alignment
    model: current
    status: completed
    reason: план указан явно
  - name: code_quality
    model: current
    status: completed
    reason: базовая проверка, mode always
  - name: tests
    model: current
    status: completed
    reason: базовая проверка, mode always
  - name: security
    model: current
    status: completed
    reason: новый публичный маршрут, service worker с областью `/`, заголовки веб-сервера
  - name: performance
    model: current
    status: completed
    reason: worker встаёт на путь каждого навигационного запроса, меняются правила кэширования статики
  - name: frontend
    model: current
    status: completed
    reason: новый Blade-компонент, изменены обе раскладки, добавлена отдельная страница
  - name: api
    model: current
    status: completed
    reason: изменён `routes/web.php`, добавлен маршрут `/offline`
  - name: database
    model: current
    status: skipped
    reason: схема, миграции, модели и запросы не затронуты
  - name: documentation
    model: current
    status: completed
    reason: изменилось пользовательское поведение и конфигурация веб-сервера
  - name: previous_reviews
    model: current
    status: skipped
    reason: цель — локальный незакоммиченный diff, удалённого PR/MR с обсуждениями нет
---

# Ревью: Установка приложения на устройство (PWA)

## Оценка

**96/100.** Реализация закрывает все четыре фазы плана и держится его границ. Проверено
независимо, а не со слов прошлых отчётов: 15 тестов `tests/Feature/ProgressiveWebAppTest.php`
проходят, Pint чист, PHPStan уровня max — без ошибок; локальный стенд отдаёт манифест
с `application/manifest+json`, `/sw.js` — с `Cache-Control: no-cache`, и заголовок
`X-Content-Type-Options: nosniff` на обоих адресах сохраняется, хотя собственный `add_header`
в блоке `/sw.js` вытесняет унаследованные; все четыре иконки совпадают с заявленными размерами,
и попиксельная проверка подтверждает, что обрезаемые залиты градиентом до самого угла,
а обычные оставляют углы прозрачными; все три адреса ярлыков манифеста существуют
в `routes/web.php`; ни `.gitignore`, ни `.dockerignore` не исключают новые файлы `public`,
поэтому до образа они доедут.

Находка одна и в рабочее приложение не попадает: новый тест единственный во всём наборе
зависит от того, поднят ли сейчас Vite dev-сервер, и при поднятом — падает. Пользователей это
не касается, но обязательную проверку `make qa` краснит, поэтому снижение небольшое.

## Покрытие

- **Execution:** main (источник — `review.execution: main` в `docs/settings.yaml`)
- **Completed:** correctness, architecture, rules, business, plan_alignment, code_quality, tests,
  security, performance, frontend, api, documentation — все текущей моделью агента
- **Skipped:** references (в плане `sources.references: []`), database (схема не затронута),
  previous_reviews (локальный diff без удалённого обсуждения)
- **Warnings:** нет
- **Frontend:** UI/UX проверены по коду и по разметке, отданной локальным стендом;
  браузерная проверка не выполнялась
- **Previous reviews:** удалённых нет. Локальные ревью
  `docs/artifacts/reviews/2026-09-21_19-24_pwa-installable-app.md` и
  `2026-09-21_19-53_pwa-installable-app.md` перепроверены по коду: все три их находки закрыты —
  в строке шапки остался один `ml-auto`, адрес регистрации worker несёт отпечаток сборки,
  раздел «Доставка статики» в `docs/arch.md` называет действующий механизм. Повторно они
  не выносятся, как и их разделы «Отклонено»

## Проблемы сверки с планом

Подтверждённых расхождений с планом нет. Состав манифеста, мета-теги обеих раскладок, маршрут
`/offline`, граница вмешательства worker, таблица состояний кнопки и заголовки отдачи отвечают
контрактам плана. Оформление кнопки установки совпадает с кнопкой пополнения строка в строку —
план требовал именно этого. Отпечаток сборки в адресе регистрации worker планом не описан,
но добавлен по прошлому ревью, служит его цели и нового риска не создаёт.

## Проблемы бизнес-логики

Нарушений карточек `docs/business/about.md` и `docs/business/telegram.md` не найдено. Обе
обновлены этой же задачей и описывают фактическое поведение: кнопка установки живёт в шапке
кабинета, в сеансе встроенного приложения Telegram её нет, без сети разделы не работают.

## Проблемы в коде

### 1. Новый тест падает, когда поднят Vite dev-сервер

Проверка «страницы объявляют отпечаток сборки, которым меняется адрес service worker» начинается
с требования, чтобы отпечаток сборки существовал. Но отпечаток берётся у живого приложения,
а не у того, что проверяет тест: пока работает сервер разработки, сборки нет вовсе, и метод
отдаёт пустоту законно — ровно так, как это описано и в самом `resources/js/pwa.js`,
и в `docs/arch.md`.

Получается тест, который проверяет не код, а состояние машины вокруг него. Разработчик,
работающий по документированному порядку — `make dev` в одном окне, `make qa` в другом, —
получает красный обязательный набор проверок с сообщением «Expecting null not to be null»
и указанием на файл, которого он не трогал. Во всём наборе тестов это единственное место,
зависящее от того, собран фронтенд или запущен сервер разработки, поэтому раньше такого
не случалось.

Есть и оборотная сторона: в том же режиме вторая половина теста ничего не проверяет. Тег
и ожидание сходятся на пустой строке, так что исчезни мета-тег со страницы совсем — проверка
этого не заметит.

#### Технические детали

- **Тип:** tests
- **Тяжесть:** low
- **Файлы:** `tests/Feature/ProgressiveWebAppTest.php:207-220` (падает строка 213)
- **Что подтверждает проблему:** `Vite::manifestHash()`
  (`vendor/laravel/framework/src/Illuminate/Foundation/Vite.php:1000-1012`) первым делом
  возвращает `null` при `isRunningHot()`, то есть при существующем `public/hot`, и только
  потом смотрит на файл перечня сборки. Файл `public/hot` создаёт цель `make dev`
  (`Makefile:35-36` — `npm run dev`), а `make init` вместо него делает `npm run build`
  (`Makefile:21`), поэтому в CI отпечаток есть и набор зелёный. Grep по `tests/` показывает,
  что `Vite::` и `manifestHash` встречаются во всём наборе только в этой строке: единственное
  упоминание `/build/assets/` в `AssetDeliveryTest.php:71` — строка внутри читаемой с диска
  конфигурации Angie, а не обращение к сборке.
- **Чем воспроизводится:** при отсутствующем `public/hot` (файл в `.gitignore:5`, рабочее дерево
  не меняется) выполнить `printf 'http://localhost:5173' > public/hot`, затем
  `docker compose exec -T app php artisan test --compact --filter='отпечаток сборки' tests/Feature/ProgressiveWebAppTest.php`
  — тест падает с `Expecting null not to be null` на `tests/Feature/ProgressiveWebAppTest.php:213`;
  после `rm -f public/hot` тот же прогон зелёный (проверено, рабочее дерево не изменилось).
- **Как исправить:** отвязать проверку от состояния окружения, сохранив её смысл. Разделить
  на две части: присутствие самого тега — `assertSee('<meta name="build-version" content="', escape: false)`
  для всех трёх ответов (`app`, `prices`, `offline`) — проверять всегда, оно и есть защищаемая
  регрессия; а совпадение значения с `Vite::manifestHash()` проверять только при собранном
  фронтенде, либо принудительно переведя `Vite` в холодный режим на время теста через
  `Vite::useHotFile()` с несуществующим путём и возвратом прежнего значения после. Просто
  снять `expect($version)->not->toBeNull()` недостаточно: без него в режиме разработки тест
  сойдётся на пустых строках и перестанет ловить пропавший мета-тег.
- **Тесты:** новых не требуется — правится сам тест. После правки прогнать
  `tests/Feature/ProgressiveWebAppTest.php` дважды: с существующим `public/hot` и без него,
  оба прогона должны быть зелёными, а удаление мета-тега из любой из трёх страниц — ронять
  проверку в обоих режимах.

## Отклонено

- **Фоновая загрузка `/offline` при установке worker подменяет «предыдущий адрес» сессии**
  (correctness): запрос проходит группу `web`, и `StartSession` записывает `/offline`
  в `_previous.url`. Потребителя у этого значения в приложении нет — grep по `app/`
  и `resources/views/` не находит ни `redirect()->back()`, ни `url()->previous()`,
  ни `->intended(`. Достижимого ущерба на текущем коде нет.
- **Собственный `add_header` в `location = /sw.js` вытесняет унаследованные заголовки**
  (security): известная особенность nginx, но `X-Content-Type-Options` в блоке продублирован
  явно, а других `add_header` выше по конфигурации нет. `curl -D -` по локальному стенду
  подтверждает `nosniff` и на `/sw.js`, и на `/manifest.webmanifest`.
- **Обработчик `activate` удаляет все кэши источника, а не только свои** (correctness):
  других создателей кэшей в приложении сегодня нет, проблема появилась бы лишь после
  гипотетической будущей правки.
- **Навигационный POST без сети получает закэшированный ответ страницы `/offline`**
  (correctness): относится к форме выхода (`account-header.blade.php:19`). Запрос и так
  не состоялся, экран «Нет соединения» понятнее браузерной ошибки, данные не теряются
  сверх уже несостоявшегося запроса.
- **`x-cloak` на кнопке установки без правила стилей дал бы её мелькание до старта Alpine**
  (frontend): правило `[x-cloak] { display: none !important; }` есть в `resources/css/app.css:11`
  и применяется ко всему приложению.
- **Манифест уходит без `charset` в заголовке типа** (correctness): `charset_types` Angie
  не покрывает `application/manifest+json`, но спецификация манифеста предписывает разбирать
  его как UTF-8 безусловно, поэтому кириллица в `name` и `description` читается верно.
- **После отказа от приглашения `installPrompt.installed` остаётся `false`** (frontend):
  событие израсходовано, `deferred` обнулён, кнопка скрыта — ровно таблица состояний плана.
- **`resources/js/pwa.js` совмещает регистрацию worker и Alpine-фабрику в одном модуле**
  (code_quality): такое устройство прямо задано фазами 3 и 4 плана, обе части относятся
  к одной возможности, риска ошибок структура не создаёт.
- **Манифест, иконки и `sw.js` могли не попасть в образ** (documentation): проверено —
  `.dockerignore` исключает из `public` только `build`, `hot` и `storage`, `.gitignore` —
  те же плюс `fonts-manifest.dev.json`; `git check-ignore` по новым файлам не срабатывает.

## Применённые фиксы
Отчёт: `docs/artifacts/review-fixes/2026-09-21_20-12_pwa-installable-app.md`
