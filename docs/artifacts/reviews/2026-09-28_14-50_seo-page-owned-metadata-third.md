---
target: "git diff HEAD и новые файлы рабочего дерева: SEO-рефакторинг после второго исправления"
plan: none
execution: main
score: 86
status: reviewed-with-warnings
result: changes-required
date: "2026-09-28 14:50"
checks:
  - name: correctness
    model: current
    status: completed
    reason: Изменены формирование HTML и обработка страниц ошибок.
  - name: architecture
    model: current
    status: completed
    reason: Изменены границы страниц, общего шаблона, сервиса SEO и веб-сервера.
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
    reason: План не указан и не определяется однозначно.
  - name: code_quality
    model: current
    status: completed
    reason: Обязательная проверка изменённого кода.
  - name: tests
    model: current
    status: completed
    reason: Тестовое покрытие изучено по исходникам; запуск запрещён пользователем.
  - name: security
    model: current
    status: completed
    reason: Изменены обработка Host, закрытых страниц и граница веб-сервера.
  - name: performance
    model: current
    status: skipped
    reason: Изменения не затрагивают существенные запросы, пакетную обработку или конкурентность.
  - name: frontend
    model: current
    status: completed
    reason: Изменены Blade-страницы, layout и первый HTML отложенных маршрутов.
  - name: api
    model: current
    status: completed
    reason: Изменены HTTP-ответы, маршруты и SEO DTO.
  - name: database
    model: current
    status: skipped
    reason: Схема, SQL и транзакции не менялись.
  - name: documentation
    model: current
    status: completed
    reason: Изменены описанные SEO-поведение и конфигурация фронта.
  - name: previous_reviews
    model: current
    status: skipped
    reason: Цель локальная; прежние локальные отчёты сверены отдельно.
---

# Ревью: SEO-данные страниц, третий проход

## Оценка

**86/100.** Одна подтверждённая ошибка средней тяжести затрагивает все стандартные HTML-страницы ошибок приложения.

## Покрытие

- **Execution:** main.
- **Completed:** correctness, architecture, rules, references, business, code_quality, tests, security, frontend, api, documentation (current).
- **Skipped:** plan_alignment — нет однозначного плана; performance и database — не затронуты; previous_reviews — локальный target.
- **Warnings:** По прямому запрету пользователя тесты, линтеры, проверки конфигурации и браузерная проверка не выполнялись. Вывод основан на исходниках приложения и установленных Laravel/Livewire.
- **Frontend:** UI/UX проверены по коду; браузерная проверка не выполнялась.
- **Previous reviews:** замечания локальных отчётов от 14:31 и 14:38 закрыты в текущих исходниках; удалённых обсуждений нет.

## Проблемы сверки с планом

Проверка плана пропущена: план не указан и не найден однозначно.

## Проблемы бизнес-логики

Подтверждённых расхождений с карточкой нет.

## Проблемы в коде

### 1. Страницы ошибок не получают SEO-данные

При ответах 404 и 500 Laravel открывает шаблон ошибки через пространство имён `errors::`. Новый composer зарегистрирован под обычным именем `errors.minimal`, поэтому он не вызывается для этого шаблона. Шаблон обращается к отсутствующему объекту SEO-данных; Laravel перехватывает ошибку рендера и отдаёт резервную страницу без согласованного `noindex` и метаданных. Уже добавленные тесты 404/500 ожидают теги, которых такой ответ не содержит.

#### Технические детали

- **Тип:** correctness.
- **Тяжесть:** medium.
- **Файлы:** `app/Providers/AppServiceProvider.php:63`, `resources/views/errors/minimal.blade.php:4`.
- **Что подтверждает проблему:** `Handler::getHttpExceptionView()` выбирает `errors::404`/`errors::500`, штатные шаблоны наследуют `errors::minimal`, а `View::callComposer()` ищет событие по точному имени view. Зарегистрировано событие только для `errors.minimal`.
- **Чем воспроизводится:** Цепочка исходников `vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php:1074` → `vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/views/404.blade.php:1` → `resources/views/errors/minimal.blade.php:4`; запрос к отсутствующему адресу или исключение при `app.debug=false` попадает в этот путь. Тесты в `tests/Feature/SeoMetadataTest.php:157` и `:208` требуют `meta robots`, но по указанию пользователя не запускались.
- **Как исправить:** Зарегистрировать `ErrorSeoComposer` для фактического имени `errors::minimal` и сохранить передачу `SeoPageData` в шаблон.
- **Тесты:** После разрешения пользователя выполнить существующие HTTP-тесты 404 и 500 из `SeoMetadataTest.php`; отдельный новый тест не требуется.

## Отклонено

- **correctness:** Внедрение сервиса параметром `render()` не является дефектом: установленный Livewire вызывает его через `ImplicitlyBoundMethod` и контейнер.
- **correctness:** Closure маршрутов `/offline` и `/telegram` не нарушают кеширование маршрутов: установленный Laravel сериализует их в `Route::prepareForSerialization()`.

## Применённые фиксы

Отчёт: `docs/artifacts/review-fixes/2026-09-28_14-52_seo-error-view-composer.md`
