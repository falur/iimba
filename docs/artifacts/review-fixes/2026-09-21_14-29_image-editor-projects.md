---
review: docs/artifacts/reviews/2026-09-21_14-18_image-editor-projects.md
date: 2026-09-21 14:29
status: done
---

# Фиксы по ревью: проекты редактора изображений

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Сорвавшееся автосохранение ничего не говорит пользователю | `packages/image-editor/src/plugins/projects/autosave.ts`, `packages/image-editor/src/plugins/projects/session.ts` | `packages/image-editor/tests/plugins-projects.test.ts` (2 ✓) | ✓ применено |
| 2 | Отправка при уходе со страницы до сервера не доходит | `packages/image-editor/src/plugins/projects/adapter.ts`, `autosave.ts`, `session.ts`, `index.ts`, `resources/js/image-editor/projects-adapter.ts`, `docs/arch.md` | `tests/Frontend/ImageEditorProjectsAdapter.test.ts` (3 ✓), `packages/image-editor/tests/plugins-projects.test.ts` (2 ✓) | ✓ применено |
| 3 | Изменение во время открытия другого проекта пропадает молча | `packages/image-editor/src/plugins/projects/session.ts` | `packages/image-editor/tests/plugins-projects.test.ts` (1 ✓) | ✓ применено |
| 4 | Неразбираемый документ отвечает 500 вместо 422 | `app/Data/ImageEditor/ImageEditorProjectDocumentRequestData.php`, `app/Data/ImageEditor/ImageEditorProjectCreateRequestData.php`, `docs/arch.md` | `tests/Feature/ImageEditor/ImageEditorProjectsApiTest.php` (1 ✓) | ✓ применено |
| 5 | Несостоявшаяся загрузка списка при входе выглядит как отсутствие проектов | `packages/image-editor/src/plugins/projects/session.ts` | `packages/image-editor/tests/plugins-projects.test.ts` (1 ✓) | ✓ применено |

### Что сделано по каждой находке

**1.** В `AutosaveOptions` заведён `onFailure(error)`; `catch` отложенной отправки передаёт
в него причину, а сессия показывает её через `context.notify(failureReason(...))` — так же,
как это делают остальные операции проектов. Череда неудач подряд объясняется один раз: флаг
`hasReportedFailure` снимается удачной отправкой и `reset()`, поэтому второе и третье подряд
сорвавшееся сохранение повторов сообщения не дают.

**2.** Признак ухода со страницы доведён до хранилища: `session.flush(isLeavingPage)` →
`autosave.flush(...)` → `send(isLeavingPage)` → `adapter.saveDocument(id, document, isLeavingPage)`.
Слушатели `pagehide` и скрытия вкладки поднимают его. Адаптер приложения ставит на такой запрос
`keepalive`. Правка транспорта не потребовалась: `keepalive` входит в штатный `RequestInit`,
а `createJsonRequest` уже раскрывает `...init` в вызов `fetch`.

Предел `keepalive` в 64 КиБ учтён: тело сверх предела браузер отказался бы отправлять вовсе,
поэтому крупная сцена уходит обычным запросом. На скрытии вкладки и сворачивании окна страница
остаётся живой и такой запрос доходит; на закрытии вкладки крупная сцена остаётся с прошлой
удачной отправки — то есть не хуже, чем было. Ограничение записано в `docs/arch.md`.

**3.** Перед заменой документа в `openProject` разбирается изменение, пришедшее пока шло чтение:
поднятый `hasMissedChange` превращается в `autosave.markChanged()` и уходит второй досохраняющей
отправкой — в прежний проект, которому эта работа и принадлежит.

**4.** В `ImageEditorProjectDocumentRequestData` добавлено правило `documentJsonRule()` рядом
с правилом размера; оно подключено в `rules()` обоих DTO. Дальше разбираемости приложение
не идёт — устройство сцены по-прежнему знает только редактор.

**5.** В сессии заведён флаг `hasFailedListing`: его поднимает отказ чтения списка и снимает
удачное чтение. Первое изменение при поднятом флаге не заводит «Без названия» вслепую, а сначала
перечитывает список и только после него решает — открыть самую свежую работу или завести новую.
Список не пришёл и во второй раз — не заводится ничего, решение ждёт следующего изменения.
Путь входа с исходным изображением флага не касается: он списка не читает, и прежнее поведение
повторной попытки завести проект у него сохранено.

## Отклонённые находки

Отклонённых нет: все пять находок воспроизведены на текущем коде до правки.

| # | Замечание | Чем подтверждено, что находка верна |
|---|-----------|-------------------------------------|
| 1 | Сорвавшееся автосохранение молчит | новые тесты неудачной отправки на коде без `onFailure` падают: `messages` пуст |
| 2 | Отправка при уходе со страницы не доходит | до правки ни один вызывающий не передавал `keepalive`; тест признака ухода на коде без него падает |
| 3 | Изменение во время открытия пропадает | тест с задерживающимся `readProject` на коде без досохранения падает: `adapter.saves` пуст |
| 4 | Неразбираемый документ отвечает 500 | тест без правила падает с `QueryException`: `SQLSTATE[22P02]: Invalid text representation: 7 ERROR: invalid input syntax for type json` |
| 5 | Отказ списка выглядит как отсутствие проектов | тест на коде без флага падает: первое изменение заводит «Без названия» при существующей работе |

Неточность в разборе находки 2 (не основание для отклонения): предложенный способ «добавить
в `RequestOptions`/`RequestInit` проброс этого флага» не нужен — `keepalive` уже входит
в `RequestInit`, и `createJsonRequest` раскрывает `...init` в вызов `fetch` без изменений.
Сам дефект — отсутствие признака у вызывающих — подтверждён и исправлен.

## Финальная проверка

- **Тесты приложения:** `docker compose exec -T app composer qa` — ✓ Pest 1074 passed (3989 assertions)
- **Тесты фронтенда приложения:** `docker compose exec -T node npm run test` — ✓ 50 passed (7 файлов)
- **Пакет редактора:** `docker compose exec -T node npm run editor:qa` — ✓ check, typecheck, 358 тестов, сборка
- **Выносимость пакета:** `make editor-portable` — ✓ изолированная установка, проверки и сборка
- **Линтер и анализ:** Pint — ✓ 567 файлов; PHPStan max — ✓ без ошибок; `composer validate --strict` — ✓;
  `composer audit --locked` — ✓ без уязвимостей
- **Заметки:** всё зелёное. Изменения не закоммичены.
