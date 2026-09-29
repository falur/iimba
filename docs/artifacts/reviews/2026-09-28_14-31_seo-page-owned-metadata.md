---
target: "git diff HEAD и новые файлы рабочего дерева: SEO-рефакторинг"
plan: none
execution: main
score: 86
status: reviewed-with-warnings
result: changes-required
date: "2026-09-28 14:31"
checks:
  - name: correctness
    model: current
    status: completed
    reason: Изменены правила формирования SEO-ответов и перенаправлений.
  - name: architecture
    model: current
    status: completed
    reason: Изменены границы ответственности страниц, общего шаблона и веб-сервера.
  - name: rules
    model: current
    status: completed
    reason: Обязательная проверка применимых правил проекта.
  - name: references
    model: current
    status: completed
    reason: Применима карточка docs/references/seo.md.
  - name: business
    model: current
    status: completed
    reason: Изменена поисковая доступность, описанная в docs/business/seo.md.
  - name: plan_alignment
    model: current
    status: skipped
    reason: План текущего исправления не указан и не определяется однозначно.
  - name: code_quality
    model: current
    status: completed
    reason: Обязательная проверка поддерживаемости изменённого кода.
  - name: tests
    model: current
    status: completed
    reason: Проверено покрытие изменённого поведения по исходникам тестов.
  - name: security
    model: current
    status: completed
    reason: Изменена обработка Host и граница между Angie и приложением.
  - name: performance
    model: current
    status: skipped
    reason: Запросы, пакетная обработка, кеши и конкурентность в рабочем пути не менялись.
  - name: frontend
    model: current
    status: completed
    reason: Изменены Blade-страницы и метаданные HTML-документа.
  - name: api
    model: current
    status: completed
    reason: Изменены SEO DTO и HTTP-контракт заголовков и редиректов.
  - name: database
    model: current
    status: skipped
    reason: Схема, модели хранения и SQL-запросы не менялись.
  - name: documentation
    model: current
    status: completed
    reason: Изменён контракт поисковой доступности и конфигурации фронта.
  - name: previous_reviews
    model: current
    status: skipped
    reason: Цель локальная, удалённых обсуждений ревью нет.
---

# Ревью: SEO-данные принадлежат странице

## Оценка

**86/100.** Один подтверждённый дефект затрагивает первый HTML девяти отложенных маршрутов и мобильное отображение; остальные предположения не включены в оценку.

## Покрытие

- **Execution:** main.
- **Completed:** correctness, architecture, rules, references, business, code_quality, tests, security, frontend, api, documentation (current).
- **Skipped:** plan_alignment — нет однозначного плана; performance и database — не затронуты их области; previous_reviews — локальный target.
- **Warnings:** По прямому запрету пользователя тесты, линтеры, проверки синтаксиса конфигурации и браузерная проверка не выполнялись. Вывод основан на исходниках.
- **Frontend:** UI/UX проверены по коду; браузерная проверка не выполнялась.
- **Previous reviews:** не применимо к локальному diff.

## Проблемы сверки с планом

Проверка плана пропущена: план не указан и не найден однозначно.

## Проблемы бизнес-логики

Подтверждённых расхождений с карточкой нет.

## Проблемы в коде

### 1. Первый HTML отложенных страниц остаётся без метаданных и viewport

При прямом открытии чатов, генераторов и истории операций Livewire сначала отдаёт общую заглушку, а содержимое страницы загружает следующим запросом. SEO-слот задан только в настоящем шаблоне страницы, тогда как раскладка теперь выводит charset, viewport, title и `noindex` исключительно из этого слота. Первый HTML этих маршрутов поэтому не содержит перечисленных тегов. На мобильном устройстве отсутствие viewport меняет масштабирование; служебные страницы также теряют запрет индексации в начальном ответе.

#### Технические детали

- **Тип:** frontend.
- **Тяжесть:** medium.
- **Файлы:** `resources/views/components/layouts/app.blade.php:14`, `resources/views/livewire/placeholders/skeleton.blade.php:7`, `resources/views/livewire/chat/chats.blade.php:6`, `routes/web.php:125`.
- **Что подтверждает проблему:** Маршруты `/transactions`, `/chats`, `/images`, `/video`, `/audio` и четыре детальных маршрута объявлены с `->defer()`; установленный Livewire вызывает `skipRender()` настоящего компонента и собирает первый ответ из `component_placeholder`. Общая заглушка не объявляет слот `seo`, а layout при его отсутствии выводит пустую строку. Имеющийся тест закрытой страницы проверяет `/app`, который не отложен (`tests/Feature/SeoMetadataTest.php:117`).
- **Чем воспроизводится:** По цепочке `routes/web.php:125-139` → `vendor/livewire/livewire/src/Features/SupportLazyLoading/SupportLazyLoading.php:98-105` → `resources/views/livewire/placeholders/skeleton.blade.php:7` → `resources/views/components/layouts/app.blade.php:14` первый ответ авторизованного GET `/chats` не получает SEO-слот.
- **Как исправить:** Передавать нейтральный SEO-набор для отложенных маршрутов уже при рендере заглушки или задать его на уровне layout из явных данных маршрута; сохранить один набор тегов после догрузки.
- **Тесты:** Добавить HTTP-тест первого ответа хотя бы одного отложенного маршрута с проверкой `viewport`, `title` и `robots=noindex`; проверить детальный маршрут с `->defer()`.

## Отклонено

Нет.

## Применённые фиксы

Отчёт: `docs/artifacts/review-fixes/2026-09-28_14-35_seo-deferred-page-head.md`
