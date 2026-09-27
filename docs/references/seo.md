# Эталон SEO-страницы и записки

## Новая публичная HTML-страница

1. Дай странице именованный маршрут и видимые H1, текст, ссылки и понятный путь к нужному инструменту. Пример: `routes/web.php`, `app/Livewire/DirectionPage.php`, `resources/views/livewire/direction-page.blade.php`.
2. Добавь индивидуальные title, description и тематические фразы в `app/Support/Seo/SeoPageResolver.php`; явно включи имя в `isKnownRoute()`. Для служебной страницы используй нейтральные значения и `noindex`.
3. Общий `app/Http/Middleware/ApplySeo.php` вставляет типизированные данные `app/Data/Seo/SeoPageData.php` через `resources/views/seo/head.blade.php`. Публичную JSON-LD размещай в корне Livewire-шаблона через `resources/views/seo/structured-data.blade.php`, чтобы переходы и Back/Forward не оставляли старые схемы.
4. Если страницу нужно обнаруживать, добавь её в `app/Actions/Seo/BuildSitemap.php`. Не помещай закрытые страницы и персональные данные в карту.
5. Проверь первый HTML, canonical, OG/Twitter, H1, `wire:navigate` и Back/Forward. `seo:audit` и `tests/Feature/SeoAuditTest.php` должны пропускать описанную страницу и отвергать новый маршрут без политики. Статические шаблоны сверяет `tests/Feature/SeoMetadataTest.php`.

## Новая или изменённая записка

`app/Actions/Article/SaveArticle.php` — единственная операция сохранения для формы Filament и MCP. Поля SEO проходят через `app/Data/Article/ArticleData.php`; пустые значения дают fallback к заголовку и предпоказу. Slug и его история сохраняются в одной транзакции, старые адреса опубликованной записки ведут прямым 301.

Изображение предпоказа получает социальную копию 1200×630, картинка текста — большую и мобильную WebP-копии. `app/Actions/Seo/PrepareArticleMedia.php` готовит размеры и недостающие копии при приёме и повторным запуском `seo:prepare-media`; просмотр не читает оригинал из S3. `app/Livewire/Article/ShowArticle.php` выдаёт Markdown без сырого HTML и адаптивные размеры изображения. На странице — один H1, дата публикации и дата изменения при отличии; SEO-разметка `BlogPosting` собирается из опубликованной записи.

Перед выпуском автор сверяет вопрос читателя, реальные возможности сервиса, источники внешних утверждений, подписи изображений и внутренние ссылки. Кодовые проверки: `tests/Feature/Article/ArticleStorageTest.php`, `tests/Feature/Article/ArticleMcpToolsTest.php` и `tests/Feature/SeoMetadataTest.php`.
