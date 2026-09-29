<?php

declare(strict_types=1);

/**
 * Доставка статики держится на согласии файлов, которые ничем друг с другом
 * не связаны: шаблоне веб-сервера, точках сборки стилей и скриптов и разметке
 * макетов. Разойдясь, они не ломают ни один сценарий — сайт просто начинает
 * весить втрое больше или отдавать файлы обработчиками PHP, и заметно это
 * становится на рабочем сервере под нагрузкой. Отсюда проверки по содержимому.
 */
function angieConfiguration(): string
{
    return (string) file_get_contents(base_path('docker/production/angie/iimba.conf'));
}

function productionCompose(): string
{
    return (string) file_get_contents(base_path('docker/production/compose.yaml'));
}

function applicationLayouts(): string
{
    return (string) file_get_contents(resource_path('views/components/layouts/app.blade.php'))
        .(string) file_get_contents(resource_path('views/components/layouts/guest.blade.php'));
}

test('каталоги статики не перекрывают маршруты приложения', function (string $path): void {
    $configuration = (string) file_get_contents(base_path($path));

    expect($configuration)
        ->toContain('try_files $uri /index.php?$query_string;')
        ->not->toContain('$uri/');
})->with([
    'docker/dev/nginx/default.conf',
    'docker/production/angie/iimba.conf',
]);

test('веб-сервер сжимает ответы обоими алгоритмами', function (): void {
    $configuration = angieConfiguration();

    expect($configuration)->toContain('gzip on;')
        ->and($configuration)->toContain('brotli on;');
});

test('сжатие охватывает стили и скрипты', function (): void {
    $configuration = angieConfiguration();

    foreach (['gzip_types', 'brotli_types'] as $directive) {
        $types = mb_substr($configuration, mb_strpos($configuration, $directive) ?: 0);
        $types = mb_substr($types, 0, mb_strpos($types, ';') ?: 0);

        expect($types)->toContain('text/css')
            ->and($types)->toContain('application/javascript');
    }
});

test('ответы приложения не минуют сжатие', function (): void {
    // Страницы приходят от PHP через FastCGI, а такие ответы Angie по умолчанию
    // не сжимает вовсе: `gzip_proxied` со значением по умолчанию пропускает мимо
    // сжатия всё, что помечено как приватное, — а Laravel помечает так каждую
    // страницу с сессией.
    expect(angieConfiguration())->toContain('gzip_proxied any;');
});

test('модуль brotli включён в окружении веб-сервера', function (): void {
    // Директива `brotli` существует только при загруженном модуле, а загружается
    // он перечнем в переменной окружения. Разойдясь, эти два файла не замедлят
    // сайт, а обрушат его: Angie не запускается с неизвестной директивой.
    expect(angieConfiguration())->toContain('brotli on;');

    expect(productionCompose())->toMatch('/ANGIE_LOAD_MODULES:[^\n]*brotli/');
});

test('собранная статика и скрипты Livewire кэшируются браузером навсегда', function (): void {
    // Имена файлов сборки несут отпечаток содержимого, а Livewire дописывает его
    // к адресу: изменение всегда приезжает новым адресом, и старый ответ устареть
    // не может. Без этих заголовков браузер переспрашивает о каждом файле на
    // каждом заходе.
    $configuration = angieConfiguration();

    foreach (['location /build/assets/', 'location /vendor/livewire/'] as $location) {
        $block = mb_substr($configuration, mb_strpos($configuration, $location) ?: 0);
        $block = mb_substr($block, 0, mb_strpos($block, '}') ?: 0);

        expect($block)->toContain('max-age=31536000')
            ->and($block)->toContain('immutable');
    }
});

test('службы приложения греют кэши фреймворка при старте', function (): void {
    // Без прогрева каждый запрос заново читает настройки и собирает таблицу
    // маршрутов. Кэши запекают значения окружения и потому не собираются в образе,
    // а файловую систему службы не делят — греет каждая своя: `app`, `horizon`,
    // `scheduler` и `bot`.
    $compose = productionCompose();

    expect(mb_substr_count($compose, 'php artisan optimize'))->toBe(4);
});

test('файлы TallStackUI не уходят на маршрут пакета', function (): void {
    // Директивы пакета подключают его файлы адресами, которые обслуживает PHP:
    // дюжина обработчиков занята отдачей статики на каждой первой загрузке.
    // Стили и скрипты вместо этого входят в сборку и отдаются веб-сервером.
    expect(applicationLayouts())->not->toContain('<tallstackui:');
});

test('стили и скрипты TallStackUI входят в сборку приложения', function (): void {
    $styles = (string) file_get_contents(resource_path('css/app.css'));
    $scripts = (string) file_get_contents(resource_path('js/app.js'));

    expect($styles)->toContain('vendor/tallstackui/tallstackui/css/v4.css')
        ->and($scripts)->toContain("import 'tallstackui'");
});

test('плагин форм не объявляется второй раз', function (): void {
    // Точка входа пакета подключает его со стратегией `class`. Повторное
    // объявление переведёт плагин на стратегию по умолчанию, и оформление полей
    // ввода изменится во всём приложении — молча, без единой ошибки.
    $styles = (string) file_get_contents(resource_path('css/app.css'));

    expect($styles)->not->toMatch("/^@plugin\s+'@tailwindcss\/forms'/m");
});

test('пути к скриптам TallStackUI берутся из перечня его сборки', function (): void {
    // Имена файлов поставки несут отпечаток содержимого и меняются с каждым
    // выпуском. Записанные в `app.js` напрямую, они пережили бы обновление пакета
    // молча: сборка нашла бы старое имя только до следующего `composer update`.
    $configuration = (string) file_get_contents(base_path('vite.config.js'));

    expect($configuration)->toContain('manifest.json')
        ->and($configuration)->toContain('isEntry');
});
