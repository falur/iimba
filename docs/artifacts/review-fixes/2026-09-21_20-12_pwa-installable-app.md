---
review: docs/artifacts/reviews/2026-09-21_20-07_pwa-installable-app.md
date: 2026-09-21 20:12
status: done
---

# Фиксы по ревью: Установка приложения на устройство (PWA)

Ревью содержит одну находку (низкой тяжести, тип tests). Раздел «Отклонено» исходного ревью —
это отклонения самого рецензента, работы они не требуют.

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Тест «страницы объявляют отпечаток сборки, которым меняется адрес service worker» падает при поднятом Vite dev-сервере: `Vite::manifestHash()` возвращает `null`, и `expect($version)->not->toBeNull()` краснит обязательный набор проверок. В том же режиме вторая половина теста сходилась на пустых строках и пропавший мета-тег не ловила | `tests/Feature/ProgressiveWebAppTest.php:206-231` | `tests/Feature/ProgressiveWebAppTest.php` — 15 ✓ без `public/hot` (70 assertions) и 15 ✓ с `public/hot` (67 assertions) | ✓ применено |

Что изменилось в проверке:

- Присутствие тега — `assertSee('<meta name="build-version" content="', escape: false)` — проверяется
  для всех трёх ответов (`app`, `prices`, `offline`) всегда, в любом режиме. Это и есть защищаемая
  регрессия: без тега `resources/js/pwa.js` не подставит отпечаток в адрес регистрации worker.
- Совпадение значения с `Vite::manifestHash()` проверяется только при собранном фронтенде
  (`if ($version !== null)`). При поднятом сервере разработки сборки нет вовсе и отпечаток пуст
  законно — ровно как описано в `resources/js/pwa.js` и `docs/arch.md`, — поэтому такое сравнение
  проверяло бы не разметку, а состояние машины вокруг неё.
- Три ответа собираются в массив и проверяются одним циклом: порядок запросов и сам набор страниц
  прежние.

Правка только тестовая: приложение, разметка и конфигурация веб-сервера не менялись.

## Отклонённые находки

Отклонённых нет: единственная находка ревью воспроизведена дословно.

- `Vite::manifestHash()` (`vendor/laravel/framework/src/Illuminate/Foundation/Vite.php:1000-1012`)
  первой строкой возвращает `null` при `isRunningHot()`, а `isRunningHot()` (там же, строка 1235) —
  это `is_file(public_path('/hot'))`.
- До правки: `printf 'http://localhost:5173' > public/hot` и прогон файла давали
  `Expecting null not to be null` на `tests/Feature/ProgressiveWebAppTest.php:213`; после `rm -f public/hot`
  тот же прогон зелёный.
- После правки прогон файла зелёный в обоих режимах.
- Мутационная проверка (удаление мета-тега, файл затем восстановлен): с поднятым `public/hot`
  тест падает при удалении тега из `resources/views/components/layouts/app.blade.php`,
  `resources/views/components/layouts/guest.blade.php` и `resources/views/offline.blade.php`
  — по отдельности, во всех трёх случаях; без `public/hot` падает так же. До правки в режиме
  разработки такое удаление проходило незамеченным.

`public/hot` перечислен в `.gitignore`, поэтому рабочее дерево ни одной из этих проверок
не изменилось.

## Финальная проверка

- **Тесты:** `make qa` (Pest) — ✓ 1228 passed, 4350 assertions
- **Линтер:** тот же прогон — Pint ✓ 599 files, PHPStan level max ✓ No errors,
  `composer validate --strict` ✓ valid, `composer audit --locked` ✓ уязвимостей нет
- **Заметки:** всё зелёное; новых тестов не требуется — правится сам тест
