# Эталон SEO-страницы и записки

## Новая публичная HTML-страница

1. Дай странице именованный маршрут и видимые H1, текст, ссылки и понятный путь к нужному инструменту. Пример: `routes/web.php`, `app/Livewire/DirectionPage.php`, `resources/views/livewire/direction-page.blade.php`.
2. В компоненте или контроллере вызови `Seo::make()` с явными title, description, keywords, robots, canonical, `OgData` и `TwitterData`. У закрытой страницы передай `noindex,follow` и `null` для canonical, OG и Twitter. В layout выводи только `@seo`; `lang`, charset и viewport остаются обычными HTML-тегами. Для картинки записки используй `Article::SEO_CONVERSION`; прочие публичные страницы задают путь, формат, размеры и alt превью в своём вызове.
3. Публичную JSON-LD пиши в соответствующем Blade-шаблоне, в корне Livewire-разметки, чтобы переходы и Back/Forward не оставляли старые схемы. Поля текущей страницы бери из `SeoData` через scoped `Seo` из контейнера, адреса других страниц — через `route()`; не передавай SEO-поля отдельными переменными в `view()`. Публичным страницам явно ставь `robots: 'index,follow'`; пустой список записок и закрытые страницы сохраняют `noindex,follow`. Приложение не проверяет Host. Именами узлов и перенаправлениями владеет Angie; локально конечный слеш нормализует nginx. Первый ответ отложенных страниц задаёт нейтральный `noindex` в скелетоне. Filament и Horizon не получают SEO-блок; их маршруты закрывает `app/Http/Middleware/NoIndex.php`.
4. Если страницу нужно обнаруживать, добавь её в `app/Actions/Seo/BuildSitemap.php`. Не помещай закрытые страницы и персональные данные в карту.
5. Проверь первый HTML, canonical, OG/Twitter, H1, `wire:navigate` и Back/Forward. `seo:audit` проверяет конфигурацию и метаданные записок; SEO-вывод страниц сверяет `tests/Feature/SeoMetadataTest.php`.

## Новая или изменённая записка

`app/Actions/Article/SaveArticle.php` — единственная операция сохранения для формы Filament и MCP. Поля SEO проходят через `app/Data/Article/ArticleData.php`; пустые значения дают fallback к заголовку и предпоказу. Slug и его история сохраняются в одной транзакции, старые адреса опубликованной записки ведут прямым 301.

Изображение предпоказа получает социальную копию 1200×630, картинка текста — большую и мобильную WebP-копии. `app/Actions/Seo/PrepareArticleMedia.php` готовит размеры и недостающие копии при приёме и повторным запуском `seo:prepare-media`; просмотр не читает оригинал из S3. `app/Livewire/Article/ShowArticle.php` выдаёт Markdown без сырого HTML и адаптивные размеры изображения. На странице — один H1, дата публикации и дата изменения при отличии; SEO-разметка `BlogPosting` собирается из опубликованной записи.

Перед выпуском автор сверяет вопрос читателя, реальные возможности сервиса, источники внешних утверждений, подписи изображений и внутренние ссылки. Кодовые проверки: `tests/Feature/Article/ArticleStorageTest.php`, `tests/Feature/Article/ArticleMcpToolsTest.php` и `tests/Feature/SeoMetadataTest.php`.
