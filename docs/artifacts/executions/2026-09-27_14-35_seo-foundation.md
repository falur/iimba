---
plan: docs/artifacts/plans/2026-09-26_22-14_seo-foundation.md
started: 2026-09-27 14:35
status: done
mode: main
current_phase: 9
completed: 2026-09-27 16:56
---

# Журнал выполнения: Полная SEO-оптимизация ИИмбы и основа будущих публикаций

## Фазы

| Фаза | Результат | Проверка | Статус |
|---|---|---|---|
| 1. Правила | Согласованы бизнес-карточки, правила и архитектура | Сверка с контрактами плана | Завершена |
| 2. Общий SEO-контур | Метаданные и политика текущих страниц | Точечные feature и DOM-тесты | Завершена |
| 3. Адреса записок | История адресов и атомарное сохранение | Точечные тесты жизненного цикла slug | Завершена |
| 4. SEO публикаций | Поля, MCP, даты и изображения | Точечные тесты публикации и медиа | Завершена |
| 5. Направления | Пять публичных страниц и главная | Тесты страниц и ручная проверка | Завершена |
| 6. Обнаружение | Пагинация, robots и sitemap | Тесты XML/HTTP и чтение через веб-сервер | Завершена |
| 7. Загрузка | Разделены публичный JS и кабинет; изображения статьи адаптированы к ширине экрана | 44 теста; мобильный Lighthouse: четыре типа страниц прошли пороги по медиане трёх прогонов | Завершена |
| 8. Зеркала | SAN-сертификат для основного имени/www, прямые редиректы и отказ чужому SNI; нормализация публичных URL | 13 тестов; Angie и Ansible syntax-check | Завершена в коде; HTTP/HTTPS-матрица ожидает применения фронта на сервере |
| 9. Контроль | Аудит, CI, эталон и инструкция выпуска | Тесты аудита, полный `make qa`, сборка | Завершена |

## Запуски

| Время | Исполнитель | Фаза | Результат | Файлы | Проверки |
|---|---|---|---|---|---|
| 14:35 | основной агент | 1 | Карточка SEO, обновлены обзор, записки, правила и архитектура | `docs/business.md`, `docs/business/{seo,about,articles}.md`, `docs/rules.md`, `docs/arch.md` | Сверка контрактов фазы с планом пройдена; `git diff --check` — успешно |
| 14:53 | основной агент | 2 | Общий head, политика индексирования, origin, зеркало/Host и превью 1200×630 | `app/Data/Seo/SeoPageData.php`, `app/Support/Seo/SeoPageResolver.php`, `app/Http/Middleware/ApplySeo.php`, `bootstrap/app.php`, `config/seo.php`, `.env.example`, `resources/views/seo/head.blade.php`, `public/images/seo-preview.png`, `tests/Feature/SeoMetadataTest.php` | `make artisan ARGS='test --compact tests/Feature/SeoMetadataTest.php'`: 8 пройдено, 59 assertions; DOM в браузере: переход, Back/Forward, по одному canonical/description/og:title, JSON-LD разбирается |
| 15:02 | основной агент | 3 | Добавочная схема и история адресов; атомарный выбор slug внутри транзакции с advisory lock; прямой 301 со старого адреса | `database/migrations/2026_09_27_145536_add_seo_fields_and_article_slug_redirects.php`, `app/Actions/Article/{SaveArticle,BuildArticleSlug}.php`, `routes/web.php`, `app/Filament/Resources/Articles/Schemas/ArticleForm.php`, `tests/Feature/Article/ArticleStorageTest.php` | 27 тестов хранения записок, 79 assertions; 37 прежних тестов хранения/раздела, 107 assertions |
| 15:07 | основной агент | 4 | SEO-поля и fallback через форму/MCP, BlogPosting, SEO-копия 1200×630, метаданные размеров и идемпотентная подготовка старых медиа | `app/Data/Article/{ArticleData,ArticleDetailsData}.php`, `app/Models/Article.php`, `app/Actions/Article/{SaveArticle,DescribeArticle}.php`, `app/Mcp/{Servers/ArticlesServer,Tools/CreateArticleTool,Tools/UpdateArticleTool,Tools/ReadArticleTool}.php`, `app/Support/Seo/SeoPageResolver.php`, `resources/views/{seo/head,livewire/article/show-article}.blade.php`, `app/Livewire/Article/ShowArticle.php`, `app/Actions/Seo/PrepareArticleMedia.php`, `app/Console/Commands/SeoPrepareMedia.php`, тесты | 88 связанных тестов, 312 assertions; сбой медиа и повтор команды проверены |
| 15:18 | основной агент | 5 | Пять страниц `/tools/*`, связанная главная, меню, карта намерений, WebPage/Service и крошки | `app/Livewire/{DirectionPage,Home}.php`, `app/Data/Seo/DirectionPageData.php`, `app/Support/Seo/{DirectionContent,SeoPageResolver}.php`, `resources/views/livewire/{direction-page,home}.blade.php`, `resources/views/components/layouts/guest.blade.php`, `resources/views/seo/{head,structured-data}.blade.php`, `routes/web.php`, `docs/business/seo.md`, `tests/Feature/PublicDirectionPagesTest.php` | 18 тестов, 135 assertions; браузер 360 px и desktop, обе темы, Livewire Back/Forward с единственной актуальной микроразметкой |
| 15:27 | основной агент | 6 | Публичные ссылки пагинации, динамические robots и sitemap без сессии, прямой запрос из nginx/Angie, удалён статический robots | `app/Livewire/Article/Articles.php`, `app/Http/Middleware/ValidateArticlePage.php`, `app/Actions/Seo/BuildSitemap.php`, `app/Http/Controllers/SeoDiscoveryController.php`, `routes/{web,seo}.php`, `bootstrap/app.php`, `docker/{dev/nginx/default.conf,production/angie/iimba.conf}`, `public/robots.txt`, `tests/Feature/{SeoDiscoveryTest,Article/ArticleSectionTest}.php` | 20 тестов, 107 assertions; nginx -t и reload; локальный веб-сервер: robots 200 text/plain, sitemap 404 при выключенной индексации |
| 15:42 | основной агент | 7 | Разделены публичный и кабинетный JS; переходы между ними перезагружают документ; настроено gzip локального nginx, размеры карточек и загрузка первого изображения | `resources/js/{app,public}.js`, `vite.config.js`, `resources/views/{components/layouts/guest,components/landing-demo,livewire/home,livewire/article/articles,livewire/auth/login}.blade.php`, `docker/dev/nginx/default.conf` | Сборка Vite успешна; публичный JS 6,45 КБ против прежних 156 КБ общего; nginx -t и gzip проверены; Lighthouse пока нестабилен из-за нагрузки соседних Docker-стеков, критерии LCP/TBT не подтверждены |
| 16:07 | основной агент | 7 | Добавлены WebP-копия 800 px, `srcset`, размеры изображений и приоритет первого кадра в записке; удалён временный тестовый материал | `app/Models/Article.php`, `app/Actions/Seo/PrepareArticleMedia.php`, `app/Livewire/Article/ShowArticle.php`, `resources/views/components/layouts/guest.blade.php`, `tests/Feature/Article/{ArticleSectionTest,ArticleStorageTest}.php` | 44 теста, 152 assertions; Lighthouse mobile DevTools throttling, три холодных прогона: главная LCP/CLS/TBT 2,249 с / 0,098 / 34 мс; направление 1,922 с / 0,097 / 13 мс; наполненный список 2,348 с / 0 / 13 мс; статья с иллюстрацией 2,225 с / 0,097 / 8 мс (медианы) |
| 16:19 | основной агент | 8 | Постоянный фронт запрашивает единый сертификат основного имени/www, перенаправляет оба зеркала одним 301, отказывает чужому Host/SNI; приложение нормализует только публичный GET/HEAD; плейбук проверяет Angie перед reload | `deploy/production/{templates/angie-iimba.conf.j2,playbook.yml,inventory.example.yml}`, `app/Http/Middleware/ApplySeo.php`, `tests/Feature/SeoMetadataTest.php`, `docs/deploy.md` | 13 SEO-тестов, 83 assertions; `ansible-playbook --syntax-check` успешно; отрендеренный шаблон `angie -t` в Angie 1.12.1 успешен. Реальная TLS/HTTP-матрица — после применения фронта на сервере |
| 16:56 | основной агент | 9 | Добавлены `seo:audit` и проверки маршрутов, метаданных, origin, slug, дубликатов; аудит включён в CI, добавлены инженерный эталон и runbook выпуска. После полного QA исправлены новые замечания PHPStan и обновлены тесты навигации под разделение JS | `app/Actions/Seo/AuditSeo.php`, `app/Console/Commands/SeoAudit.php`, `app/Actions/System/VerifyConfiguration.php`, `composer.json`, `docs/references/seo.md`, `docs/deploy.md`, `tests/Feature/{SeoAuditTest,SeoMetadataTest,NavigationLinksTest,AccountPagesTest}.php` и связанные файлы | Точечные тесты аудита и конфигурации: 23 пройдено; навигации и кабинета: 33 пройдено. Финальные `make qa` и `make npm ARGS='run build'` успешны |

## Решения и блокеры

- Место выполнения: текущая ветка `main`, прямой выбор пользователя.
- Режим: `main`, источник — `plan-execute.mode: main` из `docs/settings.yaml` (version 3). Все фазы и проверки выполняет основной агент.
- Стратегия: `phase_tests_final_checks`; в фазах запускаются только добавленные или изменённые тесты, полный `make qa` и сборка — в конце.
- Локальный MinIO не стартовал на порту 9000. В исключённом из Git `.env` согласованы порт 7900 и `AWS_URL`; тома не удалялись. После повторного `make up` бакет создан; локальный nginx перезапущен для обновления FastCGI-адреса контейнера.
- Мобильные замеры Lighthouse в фазе 7 выполняются на хосте с несколькими параллельными стеками. Три соседних контейнера `composer qa` одновременно потребляли суммарно более 500% CPU; измеренный LCP главной колебался от 3,8 до 8,7 с, TBT — от 15 до 509 мс. Повторить замеры после освобождения хоста, не засчитывать эти числа как подтверждение критерия.
- После освобождения хоста выбран один воспроизводимый профиль Lighthouse: мобильное устройство, реальное DevTools throttling, пустой профиль Chrome на каждый прогон. По нему четыре страницы прошли LCP ≤ 2,5 с, CLS ≤ 0,1 и TBT ≤ 200 мс. Симулированная модель Lighthouse показывала более высокие оценки LCP; на реальном throttling результаты записаны выше. У наполненного списка один из трёх запусков имел выброс LCP 6,6 с, поэтому после выката нужны полевые метрики.
- Шаблон Angie и плейбук проверены локально, но на рабочем сервере не применялись: изменение постоянного фронта отдельно от выката кода. Проверка действительного сертификата и HTTP/HTTPS-матрицы остаётся шагом выпуска.
- Вебмастер, Search Console, Rich Results Test и Schema Markup Validator требуют опубликованного адреса и выполняются владельцем по `docs/deploy.md` после выката. Индексация в репозитории по умолчанию выключена.

## Изменения в документации

- Фаза 1: зафиксированы целевое SEO-поведение и расхождения с текущей реализацией; обновлены правила публичной пагинации и схема общего контура.
- Фазы 4–9: дополнены карточки публикаций и SEO, инженерный эталон и инструкция выпуска.

## Финальная проверка

- `make qa` — успешно: Pint 813 файлов, PHPStan без ошибок, `seo:audit` пройден, Pest 1996 тестов и 7366 assertions, Composer validate/audit, JS-тесты и portable-сборка редактора пройдены. Первый полный прогон выявил три устаревших ожидания навигационных тестов; после обновления повторён весь `make qa`.
- `make npm ARGS='run build'` — успешно.
- `git diff --check` — успешно.
- Фазовые проверки 1–9 пройдены; фронт production и поисковые кабинеты остаются действиями выпуска, код на сервер не выкатывался.
