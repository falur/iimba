---
plan: docs/artifacts/plans/2026-09-19_14-46_articles-blog-and-mcp.md
started: 2026-09-19 15:06
status: done
mode: main
current_phase: 6
finished: 2026-09-19 18:35
---

# Журнал выполнения: Записки: публичный раздел, управление в административной части и MCP-сервер для их написания

Режим выполнения — `main`, источник: `plan-execute.mode` в `docs/settings.yaml`. Делегация фаз
и проверок запрещена: основной агент выполняет план подряд в одном контексте и сам же проверяет
каждую фазу.

Место работы — текущая ветка `иимба.рф-work-2` (ответ пользователя). Рабочее дерево на старте чистое.

Стратегия тестов — `phase_tests_final_checks`: тесты пишутся в своей фазе, в проверке фазы
запускаются только добавленные ею тесты, остальные обязательные проверки отложены до финала.

## Фазы

| Фаза | Результат | Проверка | Статус |
|---|---|---|---|
| 1. Согласовать требования, архитектуру и правила | Документы описывают раздел записок и точку MCP | Состояние `docs/business.md`, `docs/business/articles.md`, `docs/business/admin.md`, `docs/business/about.md`, `docs/arch.md`, `docs/rules.md` | **passed** |
| 2. Хранение записок и жизненный цикл картинок | Записка создаётся Action-ом, картинки живут в медиатеке и уходят с записью | `php artisan test tests/Feature/Article/ArticleStorageTest.php` — 17 passed | **passed** |
| 3. Раздел административной части | Администратор с правом заводит и публикует записку | `php artisan test tests/Feature/Article/ArticleAdministrationTest.php` — 8 passed | **passed** |
| 4. Публичный раздел «Записки» | Гость читает опубликованные записки, черновик недоступен | `php artisan test tests/Feature/Article/ArticleSectionTest.php` — 12 passed | **passed** |
| 5. Точка входа MCP | Верный токен — доступ, чужой и пустой — 401 | `php artisan test tests/Feature/Article/ArticleMcpAccessTest.php` — 8 passed | **passed** |
| 6. Инструменты MCP для работы с записками | AI-клиент ведёт записку от заголовка до публикации | `php artisan test tests/Feature/Article/ArticleMcpToolsTest.php` — 20 passed | **passed** |

## Запуски

| Время | Исполнитель | Фаза | Результат | Файлы | Проверки |
|---|---|---|---|---|---|
| 15:06–15:20 | основной агент | 1 | completed | `docs/business/articles.md` (новый), `docs/business.md`, `docs/business/admin.md`, `docs/business/about.md`, `docs/arch.md`, `docs/rules.md` | passed: все шесть документов содержат перечисленное фазой |
| 15:20–15:45 | основной агент | 2 | completed | миграция `create_articles_table`, `app/Models/Article.php`, `database/factories/ArticleFactory.php`, `app/Support/ArticleAttachments.php`, `app/Actions/Article/{BuildArticleSlug,SaveArticle,PruneArticleAttachments,ArticleWithoutPreviewImageException}.php`, `app/Data/Article/ArticleData.php`, `routes/console.php`, `tests/Feature/Article/ArticleStorageTest.php`, `tests/Feature/QueueRoutingTest.php` | passed: `ArticleStorageTest` 17 passed, `QueueRoutingTest` 40 passed |
| 15:45–16:15 | основной агент | 3 | completed | `app/Enums/Permission.php`, `database/updates/2026_09_19_151307_add_article_permissions.php`, `app/Policies/ArticlePolicy.php`, `app/Filament/Resources/Articles/**`, `app/Providers/Filament/AdminPanelProvider.php`, `app/Support/ArticleAttachments.php` (`isTemporary`), `database/factories/ArticleFactory.php`, `tests/Feature/Article/ArticleAdministrationTest.php` | passed: `ArticleAdministrationTest` 8 passed, `ArticleStorageTest` + `DeploymentDataTest` 33 passed |
| 16:15–16:40 | основной агент | 4 | completed | `app/Livewire/Article/{Articles,ShowArticle}.php`, `resources/views/livewire/article/*.blade.php`, `routes/web.php`, `resources/views/components/layouts/guest.blade.php`, `tests/Feature/Article/ArticleSectionTest.php` | passed: `tests/Feature/Article` 37 passed; затронутые раскладкой `NavigationLinksTest`, `DeferredPagesTest`, `PublicPagesTest`, `WebAnalyticsTest` — 43 passed |
| 16:40–17:20 | основной агент | 5 | completed | `composer.json`/`composer.lock` (`laravel/mcp ^1.0`, `laravel/boost` → v2.9.1), `routes/ai.php`, `app/Mcp/Servers/ArticlesServer.php`, `app/Http/Middleware/VerifyArticlesMcpToken.php`, `config/articles.php`, `app/Providers/AppServiceProvider.php`, `.env.example`, `deploy/production/env.example`, `docs/deploy.md`, `tests/Feature/Article/ArticleMcpAccessTest.php` | passed: `ArticleMcpAccessTest` 8 passed |
| 17:20–18:10 | основной агент | 6 | completed | `app/Enums/ArticleState.php`, `app/Data/Article/{ArticleReferenceData,ArticleListRequestData,ArticleSummaryData,ArticleListData,ArticleDetailsData,ArticleSavedData,ArticleImageSourceData,ArticleImageUploadedData}.php`, `app/Actions/Article/{FindArticle,DescribeArticle,ListArticles,ReceiveArticleImage,ArticleNotFoundException,ArticleImageRejectedException}.php`, `app/Mcp/Tools/*.php`, `app/Mcp/Servers/ArticlesServer.php`, `tests/Feature/Article/ArticleMcpToolsTest.php` | passed: `ArticleMcpToolsTest` 20 passed |

## Решения и блокеры

- 2026-09-19 18:20 — `docs/business/about.md` уже до этой работы расходился с реализацией: раздел
  «Расхождения с реализацией» называет нереализованными генерацию изображений и видео и пополнение
  через ЮKassa, хотя `docs/arch.md` считает их сделанными. Планом эта правка не заказана,
  и трогать её здесь не стали — вынесено вопросом к владельцу.

- 2026-09-19 15:20 — `laravel/mcp 1.0.0` не вставал: `laravel/boost v2.7.0` требовал
  `laravel/mcp ^0.7.1|^0.8.0|^0.9.0`. Разрешено обновлением `laravel/boost` до `v2.9.1` внутри
  его же объявленного `^2.2` — состав зависимостей от этого не меняется, меняется только lock.
  Сам `laravel/mcp` добавлен как `^1.0`, установленная версия — 1.0.0, как в плане.
- 2026-09-19 15:21 — `composer require` прогнал скрипт `boost:update`, и тот перезаписал
  сгенерированные блоки `AGENTS.md`, `CLAUDE.md`, `boost.json` и каталоги `.claude/skills`,
  `.agents/skills`, `.cursor/skills`. Это штатный вывод обновления boost, планом не заказанный;
  правки не откатывались — их владелец сам boost.
- 2026-09-19 15:23 — предел частоты вынесен именованным ограничителем `mcp`
  в `AppServiceProvider`, а не строкой `throttle:60,1` в маршруте: строка читает настройку
  однажды при регистрации маршрутов, поэтому значение из окружения не применялось бы
  без пересборки кэша маршрутов.

- 2026-09-19 15:14 — `fake()->realText()` в фабрике падает на PHP 8.5: русская локаль Faker зовёт
  `iconv('UTF-8', 'UTF-8//IGNORE', …)`, а `//IGNORE` при совпадающих кодировках больше не разрешён.
  Текст записки в фабрике задан строкой, обходных путей вокруг проверки не добавлялось.

- 2026-09-19 15:06 — режим `main` взят из `plan-execute.mode`; критерии `auto` не применяются,
  потому что режим задан явно настройкой.
- 2026-09-19 15:06 — вызов скила пришёл с путём к ревью плана
  `docs/artifacts/plan-reviews/2026-09-19_15-00_articles-blog-and-mcp.md`. Исполняется план, на который
  оно ссылается: `docs/artifacts/plans/2026-09-19_14-46_articles-blog-and-mcp.md`. Актуальное ревью —
  `2026-09-19_15-04`, статус `ready`, score 100.

## Найдено ручной проверкой после плана

- 2026-09-19 16:00 — вставка изображения в редакторе не работала, и причина оказалась вне записок.
  `RequireCompleteProfile` разрешал `*livewire.update`, но не `livewire.upload-file`
  и `livewire.preview-file`, поэтому загрузка файла отвечала переадресацией на шаг профиля.
  Браузер ждёт от неё JSON и падал на разборе HTML: кнопка молча не срабатывала. Задевало любого
  администратора с незаполненным профилем — то есть первого администратора, которого создаёт
  развёртывание и который шага профиля не проходит по замыслу самого middleware. Ломались все
  загрузки в панели, включая картинку предпоказа. Оба маршрута добавлены в перечень разрешённых,
  поведение закрыто тестами в `tests/Feature/ProfileStepTest.php`. Проверено браузером:
  `upload-file` отвечает 200, адрес встаёт в разметку, записка сохраняется с обеими картинками.
- 2026-09-19 16:05 — открытый вопрос: вошедшего с незаполненным профилем публичная страница записки
  уводит на `/profile` — в перечне разрешённых есть только `home` и юридические документы. Это
  расходится с карточкой «Раздел записок открыт всем: вход не нужен», но так же ведут себя `prices`
  и `contacts` до этой работы. Решение за владельцем, здесь не менялось.

## Изменения в документации

- `docs/business/articles.md` — новая карточка: состав записки, состояния, адрес, что видит
  читатель, картинки внутри текста, кто пишет записки, границы.
- `docs/business.md` — строка карточки записок между «Генерация видео» и «Административная часть».
- `docs/business/admin.md` — раздел «Записки», права раздела в «Ролях и правах», упоминание
  в вводной строке и в «Расхождениях с реализацией».
- `docs/business/about.md` — публичный раздел «Записки» среди возможностей, ведение записок
  в строке административной части.
- `docs/arch.md` — записки в «Текущем состоянии» и перечне слоёв; `Actions/Article`, `Data/Article`,
  `Livewire/Article` и `Mcp/{Servers,Tools}` в структуре каталогов; слой `Mcp` в «Слоях
  и ответственности» и в направлениях зависимостей; точка MCP как второе входящее обращение извне
  вместо «единственного»; три строки владения данными записок; суточная уборка в перечне задач
  расписания очереди `default`; строка AI-клиента во внешних интеграциях и абзац про её защиту.
- `docs/rules.md` — исключение для заголовка вкладки страницы записки в правиле про счётчик.

## Финальная проверка

Стратегия `phase_tests_final_checks`: полный набор запущен один раз, в конце плана.
Команда — `docker compose run --rm -T app composer qa`, тот же набор, что даёт цель `make qa`.

| Проверка | Результат |
|---|---|
| Pint | `PASS` — 531 файл |
| PHPStan уровня `max` | `[OK] No errors` — 434 файла |
| Pest, весь набор | `Tests: 1051 passed (3861 assertions)`, 119 с, 8 процессов |
| `composer validate --strict` | `./composer.json is valid` |
| `composer audit --locked` | `No security vulnerability advisories found.` |

Код возврата — `0`.

Правки по ходу финальной проверки:

- Pint переформатировал `AppServiceProvider`, `UpdateArticleTool`, `ArticlesServer`, `ArticleForm`
  и `ArticleMcpAccessTest`: порядок импортов, неиспользованные импорты, пробелы.
- PHPStan нашёл 32 нарушения: 30 — правило `iimba.namedArguments` в новых файлах, 2 — нетипизированные
  замыкания фильтра состояния в `ArticlesTable`. Исправлены причины: аргументы поименованы,
  замыканиям задан тип `Builder`. Ни игноров, ни послаблений конфигурации не добавлялось.
- Один существующий тест — `tests/Feature/Filament/PaymentResourceTest.php`, «пункт «Платежи» стоит
  в меню панели сразу после денежных операций» — сверял точный перечень пунктов безымянной группы
  меню. В него добавился пункт «Записки» фазы 3; ожидание в тесте обновлено.
