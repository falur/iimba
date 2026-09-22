---
target: незакоммиченные изменения рабочего дерева `иимба.рф-work-2` — установка приложения на устройство (PWA)
plan: docs/artifacts/plans/2026-09-21_09-16_pwa-installable-app.md
execution: main
score: 96
status: reviewed
result: changes-required
date: 2026-09-21 20:46
checks:
  - name: correctness
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, mode always
  - name: architecture
    model: claude-opus-5[1m]
    status: completed
    reason: добавлен новый способ доставки статики и клиентский слой service worker
  - name: rules
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, mode always
  - name: references
    model: claude-opus-5[1m]
    status: skipped
    reason: в плане `sources.references: []` — применимых карточек нет
  - name: business
    model: claude-opus-5[1m]
    status: completed
    reason: меняется пользовательское поведение, есть карточки about.md и telegram.md
  - name: plan_alignment
    model: claude-opus-5[1m]
    status: completed
    reason: план указан во входе
  - name: code_quality
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, mode always
  - name: tests
    model: claude-opus-5[1m]
    status: completed
    reason: базовая проверка, mode always
  - name: security
    model: claude-opus-5[1m]
    status: completed
    reason: новый публичный маршрут, кэш в браузере и заголовки веб-сервера
  - name: performance
    model: claude-opus-5[1m]
    status: completed
    reason: перехват запросов service worker и повторные обращения при регистрации
  - name: frontend
    model: claude-opus-5[1m]
    status: completed
    reason: новая кнопка шапки, новая страница и мета-теги обеих раскладок
  - name: api
    model: claude-opus-5[1m]
    status: completed
    reason: новый маршрут `/offline` и статические контракты манифеста
  - name: database
    model: claude-opus-5[1m]
    status: skipped
    reason: схема и хранилище не затронуты
  - name: documentation
    model: claude-opus-5[1m]
    status: completed
    reason: изменены arch.md, deploy.md и карточки business
  - name: previous_reviews
    model: claude-opus-5[1m]
    status: skipped
    reason: цель — локальное рабочее дерево, удалённого PR/MR с обсуждениями нет
---

# Ревью: установка приложения на устройство (PWA)

## Оценка

**96/100.** Реализация закрывает план целиком и проверяется фактами, а не на слово: все 15 тестов
`ProgressiveWebAppTest` зелёные, Pint и PHPStan уровня max чистые, локальный стенд отдаёт манифест
типом `application/manifest+json`, а `/sw.js` — с `Cache-Control: no-cache` и сохранённым `nosniff`.
Иконки проверены по пикселям: у обрезаемых углы залиты индиговым `#4F46E5` без прозрачности,
у обычных — прозрачные, то есть комплект собран именно так, как описан. Адреса манифеста сверены
с реальными маршрутами, включая неочевидный `/video` в единственном числе.

Снижение — за одну низкую находку: страница-приёмник Telegram тоже регистрирует service worker,
но единственная из четырёх страниц приложения не несёт отпечаток сборки, поэтому регистрация
перебрасывается между двумя адресами и переустанавливает worker дважды за каждый вход
во встроенное приложение.

## Покрытие

- **Execution:** main (источник — `review.execution: main` в `docs/settings.yaml`)
- **Completed:** correctness, architecture, rules, business, plan_alignment, code_quality, tests,
  security, performance, frontend, api, documentation — все текущей моделью `claude-opus-5[1m]`
- **Skipped:** references (в плане `sources.references: []`), database (схема и хранилище
  не затронуты), previous_reviews (цель — локальное рабочее дерево, удалённых обсуждений нет)
- **Warnings:** нет
- **Frontend:** UI/UX проверены по коду и по разметке, отданной локальным стендом
  (`/offline` и рендер `x-install-app-button`); браузерная проверка не выполнялась
- **Previous reviews:** удалённых нет. Находки четырёх локальных ревью перепроверены по коду
  и подтверждены применёнными: единственный `ml-auto` на правой группе шапки
  (`app.blade.php:72-76`), отпечаток сборки против вечного офлайн-экрана (`pwa.js:55-59`),
  объяснение свежести worker отпечатком, а не заголовком (`arch.md:844-848`), защита теста
  от поднятого Vite (`ProgressiveWebAppTest.php:228`) и снятое требование ручного перезапуска
  `iimba.service` (`deploy.md:133-137`, сверено с `restart_environment` в `deploy/production/deploy.sh`)
- **Выполненные проверки:** `php artisan test tests/Feature/ProgressiveWebAppTest.php` — 15 passed
  (70 assertions); вместе с `AssetDeliveryTest` — 25 passed; `tests/Feature/Telegram` — 67 passed;
  `vendor/bin/pint --test app tests` — passed; `composer types:check` — no errors (487 файлов)

## Проблемы сверки с планом

Расхождений нет. Все четыре фазы выполнены, контракты плана соблюдены: состав манифеста,
мета-теги обеих раскладок, заголовки отдачи, маршрут `/offline`, граница вмешательства worker
и таблица состояний кнопки. Все семь сценариев из раздела «Тесты и проверки» закрыты тестами;
сверх плана добавлены четыре теста из циклов исправлений.

Механизма отпечатка сборки в плане нет — он появился по первому ревью. Это добавление служит
цели плана (свежесть офлайн-экрана) и зафиксировано в `docs/arch.md`, поэтому отклонением
не считается; его побочный эффект разобран находкой ниже.

## Проблемы бизнес-логики

Нарушений нет. Карточка `docs/business/about.md` описывает установку, отдельное окно с кабинета,
экран «Нет соединения» и прямо называет границу «без сети разделы не работают» — реализация
этому соответствует. Карточка `docs/business/telegram.md` перечисляет отсутствие кнопки установки
среди отличий встроенного приложения, и это закрыто и кодом (`@unless ($miniApp)`),
и тестом «в сеансе встроенного приложения Telegram кнопки установки нет».

## Проблемы в коде

### 1. Страница входа из Telegram ставит service worker по адресу без отпечатка сборки

Свежесть офлайн-экрана держится на одном приёме: адрес регистрации worker несёт отпечаток сборки,
поэтому каждый выкат меняет адрес, браузер ставит worker заново, а тот перекладывает в кэш свежую
страницу. Отпечаток приложение объявляет мета-тегом `build-version` — он есть в раскладке кабинета,
в гостевой раскладке и на самой офлайн-странице.

Но полноценных HTML-страниц в приложении не три, а четыре. Страница-приёмник встроенного приложения
Telegram подключает ту же сборку `app.js`, а значит тоже регистрирует worker, — и единственная
из четырёх мета-тега не несёт. Без тега модуль регистрации возвращает адрес без отпечатка,
и вход во встроенное приложение переставляет регистрацию с версионного адреса на безверсионный.
Сразу после этого человек попадает в кабинет, и та же регистрация возвращается на версионный адрес.

Для браузера смена адреса скрипта — это новый worker, поэтому каждый вход во встроенное приложение
Telegram переустанавливает worker дважды, и каждая установка заново загружает `/offline` запросом
`cache: 'reload'`, то есть мимо кэша браузера, прямо в приложение. Данные от этого не портятся
и экран не устаревает — оба перескока сами обновляют кэш, — но это удвоенная лишняя работа
на каждом входе из бота и разошедшийся с самим собой механизм: `docs/arch.md` описывает отпечаток
как общее правило, а одна страница из него выпала.

#### Технические детали

- **Тип:** correctness
- **Тяжесть:** low
- **Файлы:** `resources/views/telegram/entry.blade.php:1-22` (тега `build-version` нет,
  при этом строка 21 подключает `app.js`), `resources/js/pwa.js:55-59`,
  `resources/js/app.js:28`, `docs/arch.md:846-850`
- **Что подтверждает проблему:** `resources/js/pwa.js:56-58` —
  `const version = document.querySelector('meta[name="build-version"]')?.content ?? '';`
  и `return version === '' ? '/sw.js' : '/sw.js?v=...'`: без тега адрес остаётся безверсионным.
  `resources/js/app.js:28` вызывает `registerServiceWorker()` безусловно, на любой странице
  с этой сборкой. `resources/views/telegram/entry.blade.php:21` —
  `@vite(['resources/css/app.css', 'resources/js/app.js'])`, то есть сборка там есть.
  По спецификации service worker регистрация с другим адресом скрипта не попадает
  под ранний выход алгоритма Update и всегда порождает установку нового worker.
  `docs/arch.md:848` при этом утверждает: «обе раскладки и офлайн-страница объявляют мета-тег
  `build-version`» — страница `/telegram` в этом перечислении отсутствует, хотя worker ставит тоже.
- **Чем воспроизводится:** на поднятом локальном стенде
  `curl -s http://localhost:8086/telegram | grep -c build-version` → `0`,
  тогда как `curl -s http://localhost:8086/prices | grep -c build-version` → `1`
  и то же для `/app` и `/offline`.
- **Как исправить:** добавить в `<head>` страницы `resources/views/telegram/entry.blade.php`
  ту же строку, что в раскладках:
  `<meta name="build-version" content="{{ \Illuminate\Support\Facades\Vite::manifestHash() }}">`.
  Одна строка выравнивает адрес регистрации на всех страницах, и перескоков не остаётся.
  Заодно дописать `/telegram` в перечисление страниц в `docs/arch.md:848`.
  Альтернатива — не регистрировать worker на этой странице вовсе, но она шире: прошлое ревью
  уже признало регистрацию во встроенном приложении допустимой, и менять это решение здесь незачем.
- **Тесты:** расширить существующий тест «страницы объявляют отпечаток сборки, которым меняется
  адрес service worker» в `tests/Feature/ProgressiveWebAppTest.php:207-232` — добавить
  `$this->get(route('telegram.entry'))` четвёртым ответом в массив `$responses`. Проверка тега
  и значения уже написана циклом, отдельного теста не нужно.

## Отклонено

- **Манифест жёстко задаёт `/app`, `/chats`, `/images` и `/video`, и ни один тест не проверяет,
  что эти адреса существуют** (tests): все четыре сверены с `php artisan route:list` и разрешаются
  сегодня, включая неочевидный `/video` в единственном числе при имени маршрута `videos.index`.
  Поломка возможна только после будущего переименования маршрута — дефекта в текущем коде нет.
- **Журнал выполнения называет 13 тестов и ручной перезапуск `iimba.service`**
  (documentation): `docs/artifacts/executions/2026-09-21_09-37_pwa-installable-app.md:44,59` —
  это исторический отчёт о прогоне 09:37–09:59, а последующие уточнения записаны
  в отчётах `docs/artifacts/review-fixes/`. Журнал задним числом не переписывается.
- **В локальном nginx у `add_header Cache-Control "no-cache"` нет `always`, в отличие
  от рабочего шаблона** (code_quality): `docker/dev/nginx/default.conf:24` против
  `docker/production/angie/iimba.conf:136`. Для существующего статического файла ответ всегда `200`,
  и заголовок доходит без `always` — подтверждено `curl -sI http://localhost:8086/sw.js`.
- **Офлайн-страница тянет всю сборку `app.js` с TallStackUI, редактором и графиками ради одной
  кнопки перезагрузки** (performance): `resources/views/offline.blade.php:27`. Запрос
  `cache: 'reload'` при установке worker перезагружает только сам HTML, а показывается страница
  без сети из HTTP-кэша браузера; решение зафиксировано в разделе «Принятые решения» плана.
- **`docs/business/telegram.md` и комментарий раскладки оба говорят «четыре отличия»,
  но перечисляют разные наборы** (documentation): `docs/business/telegram.md:31-34` считает подвал
  и уведомление о cookie отдельно и не упоминает мост Telegram, комментарий
  `app.blade.php:5-9` — наоборот. Каждый перечень верен для своего читателя, и так же
  было в исходной редакции с тремя отличиями.
- **Страница-приёмник Telegram не объявляет ни манифест, ни `theme-color`** (frontend):
  установки во встроенном приложении нет по решению задачи, оно записано в карточке
  `docs/business/telegram.md` и в плане.

## Применённые фиксы
Отчёт: `docs/artifacts/review-fixes/2026-09-21_20-56_pwa-installable-app.md`
