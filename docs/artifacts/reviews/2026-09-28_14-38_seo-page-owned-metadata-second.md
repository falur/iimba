---
target: "git diff HEAD и новые файлы рабочего дерева: SEO-рефакторинг и редиректы Angie/nginx"
plan: none
execution: main
score: 97
status: reviewed-with-warnings
result: changes-required
date: "2026-09-28 14:38"
checks:
  - name: correctness
    model: current
    status: completed
    reason: Изменены SEO-ответы и серверные перенаправления.
  - name: architecture
    model: current
    status: completed
    reason: Изменено распределение ответственности между страницами, шаблоном и веб-сервером.
  - name: rules
    model: current
    status: completed
    reason: Обязательная сверка с правилами проекта.
  - name: references
    model: current
    status: completed
    reason: Применима карточка docs/references/seo.md.
  - name: business
    model: current
    status: completed
    reason: Изменена поисковая доступность из docs/business/seo.md.
  - name: plan_alignment
    model: current
    status: skipped
    reason: План текущего исправления не указан и не определяется однозначно.
  - name: code_quality
    model: current
    status: completed
    reason: Обязательная проверка поддерживаемости кода.
  - name: tests
    model: current
    status: completed
    reason: Покрытие проверено по исходникам без запуска тестов.
  - name: security
    model: current
    status: completed
    reason: Изменена граница Host и HTTP-ответов между Angie и PHP.
  - name: performance
    model: current
    status: skipped
    reason: Запросы, кеши, пакетная обработка и горячие пути существенно не менялись.
  - name: frontend
    model: current
    status: completed
    reason: Изменены Blade-страницы, layout и первый HTML отложенных маршрутов.
  - name: api
    model: current
    status: completed
    reason: Изменён HTTP-контракт редиректов и SEO-заголовков.
  - name: database
    model: current
    status: skipped
    reason: Схема, хранимые модели, SQL и транзакции не менялись.
  - name: documentation
    model: current
    status: completed
    reason: Изменены конфигурация фронта и описанный SEO-контракт.
  - name: previous_reviews
    model: current
    status: skipped
    reason: Цель локальная, удалённых обсуждений ревью нет; локальный прошлый отчёт сверен отдельно.
---

# Ревью: SEO-данные страниц, повторная проверка

## Оценка

**97/100.** Одна подтверждённая находка низкой тяжести: новый SEO-контур нарушает прямое правило проекта о получении зависимостей. Функциональных дефектов по исходникам не подтверждено.

## Покрытие

- **Execution:** main.
- **Completed:** correctness, architecture, rules, references, business, code_quality, tests, security, frontend, api, documentation (current).
- **Skipped:** plan_alignment — нет однозначного плана; performance и database — их области не затронуты; previous_reviews — локальный target.
- **Warnings:** По прямому запрету пользователя тесты, линтеры, проверки конфигурации и браузерная проверка не выполнялись; вывод только по исходникам.
- **Frontend:** UI/UX проверены по коду; браузерная проверка не выполнялась.
- **Previous reviews:** замечание локального отчёта `2026-09-28_14-31_seo-page-owned-metadata.md` об отсутствии тегов в первом HTML закрыто по цепочке `->defer()` → route defaults → layout → `livewire.placeholders.seo`; удалённых обсуждений нет.

## Проблемы сверки с планом

Проверка плана пропущена: план не указан и не найден однозначно.

## Проблемы бизнес-логики

Подтверждённых расхождений с карточкой нет.

## Проблемы в коде

### 1. SEO-шаблоны вручную получают сервис из контейнера

Новый SEO-контур получает сервис непосредственно в Blade-страницах и заглушке отложенных страниц. Это прямо нарушает правило проекта о внедрении зависимостей; тот же сервис использует фасад конфигурации в прикладном классе. Зависимость каждой страницы остаётся скрытой от её компонента и обнаруживается лишь при выполнении шаблона, что особенно заметно при добавлении новых страниц без существующих HTTP-тестов.

#### Технические детали

- **Тип:** rules.
- **Тяжесть:** low.
- **Файлы:** `resources/views/livewire/home.blade.php:1`, `resources/views/livewire/placeholders/seo.blade.php:1`, `resources/views/seo/structured-data.blade.php:3`, `app/Support/Seo/SeoPage.php:58` (аналогичные вызовы `app(SeoPage::class)` есть в остальных изменённых шаблонах).
- **Что подтверждает проблему:** `docs/rules.md:38-45` требует получать сервисы внедрением, запрещает `app()` вне сервис-провайдеров и `config/`, а фасады допускает в Blade, но не в классе `app/Support/Seo`.
- **Чем воспроизводится:** По исходникам `@php($seoPage = app(\\App\\Support\\Seo\\SeoPage::class)->publicPage(...))` и `Config::string('app.url')` в новом сервисе.
- **Как исправить:** Передавать `SeoPage` в Livewire-компоненты через параметры методов и отдавать готовый `SeoPageData` шаблону; для статических и ошибочных страниц использовать разрешённую точку внедрения. Конфигурацию в `SeoPage` читать через внедрённый контракт.
- **Тесты:** Сохранить существующие HTTP-тесты SEO-страниц и первого ответа `->defer()`; отдельный тест для самого правила не нужен.

## Отклонено

- **frontend:** Нейтральный заголовок «Кабинет» на первом HTML отложенных страниц соответствует принятому исправлению; этот ответ содержит viewport и `noindex`, а пользовательские данные в метаданные не попадают.

## Применённые фиксы

Отчёт: `docs/artifacts/review-fixes/2026-09-28_14-45_seo-injected-dependencies.md`
