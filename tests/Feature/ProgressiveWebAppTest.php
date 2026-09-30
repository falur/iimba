<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\MiniAppSession;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Vite;

/**
 * Установка приложения на устройство держится на файлах, которые приложение
 * не отдаёт и потому запросом в тесте не видны: манифест, иконки и service
 * worker лежат в `public`, а веб-сервер отдаёт их мимо PHP. Разойдясь между
 * собой, они ничего не ломают в сценариях — браузер просто перестаёт предлагать
 * установку, и заметно это становится только на устройстве. Отсюда проверки
 * по содержимому, как в `AssetDeliveryTest`.
 */

/**
 * @return array<string, mixed>
 */
function applicationManifest(): array
{
    $manifest = json_decode(
        json: (string) file_get_contents(public_path('manifest.webmanifest')),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    );

    return is_array($manifest) ? $manifest : [];
}

function installableLayouts(): string
{
    return (string) file_get_contents(resource_path('views/components/layouts/app.blade.php'))
        .(string) file_get_contents(resource_path('views/components/layouts/guest.blade.php'));
}

/**
 * Блок `location` целиком: вложенный `types { }` закрывается своей скобкой,
 * поэтому границу блока задаёт баланс скобок, а не первая закрывающая.
 */
function webServerLocationBlock(string $location): string
{
    $configuration = (string) file_get_contents(base_path('docker/production/angie/iimba.conf'));

    $start = mb_strpos(haystack: $configuration, needle: $location);

    if ($start === false) {
        return '';
    }

    $depth = 0;
    $block = '';

    foreach (mb_str_split(mb_substr(string: $configuration, start: $start)) as $character) {
        $block .= $character;

        if ($character === '{') {
            $depth++;
        }

        if ($character === '}' && --$depth === 0) {
            break;
        }
    }

    return $block;
}

test('манифест объявляет приложение автономным и стартующим с кабинета', function (): void {
    // Без `display` и `start_url` установка даёт ярлык на публичную главную
    // в обычной вкладке браузера — то есть ничего, кроме закладки.
    $manifest = applicationManifest();

    expect($manifest)->toMatchArray([
        'id' => '/',
        'name' => 'ИИмба — агрегатор нейросетей',
        'short_name' => 'ИИмба',
        'lang' => 'ru',
        'start_url' => '/app',
        'scope' => '/',
        'display' => 'standalone',
        'background_color' => '#f8fafc',
        'theme_color' => '#ffffff',
    ])->and($manifest['description'] ?? '')->not->toBeEmpty();
});

test('манифест ведёт ярлыками в разделы генерации', function (): void {
    $shortcuts = applicationManifest()['shortcuts'] ?? [];

    expect(array_column(array: $shortcuts, column_key: 'url', index_key: 'name'))->toBe([
        'Чаты' => '/app/chats',
        'Изображения' => '/app/images',
        'Видео' => '/app/video',
    ]);
});

test('каждая иконка манифеста существует и совпадает с заявленным размером', function (): void {
    // Иконка меньше заявленного размера установку не отменяет: система
    // растянет её и покажет размытой, а узнать об этом можно только с экрана
    // устройства.
    $icons = applicationManifest()['icons'] ?? [];

    expect($icons)->not->toBeEmpty();

    foreach ($icons as $icon) {
        $path = public_path(ltrim(string: (string) $icon['src'], characters: '/'));

        expect($path)->toBeFile();

        [$width, $height] = getimagesize($path) ?: [0, 0];

        expect(sprintf('%dx%d', $width, $height))->toBe($icon['sizes']);
    }
});

test('манифест несёт иконки обрезаемой формы обоих размеров', function (): void {
    // Без `maskable` система обрезает по своей форме обычную иконку вместе
    // с прозрачными полями и срезает знак.
    $icons = applicationManifest()['icons'] ?? [];

    $maskable = array_filter(
        array: $icons,
        callback: static fn (array $icon): bool => ($icon['purpose'] ?? '') === 'maskable',
    );

    expect(array_column(array: $maskable, column_key: 'sizes'))->toBe(['192x192', '512x512']);
});

test('обе раскладки называют манифест и мета-теги установленного приложения', function (): void {
    // Манифест, не названный разметкой, браузер не ищет: установку он
    // не предложит ни своим меню, ни событием для кнопки приложения.
    $layouts = installableLayouts();

    $tags = [
        '<link rel="manifest" href="/manifest.webmanifest">',
        'name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)"',
        'name="theme-color" content="#18181b" media="(prefers-color-scheme: dark)"',
        'name="apple-mobile-web-app-capable" content="yes"',
        'name="apple-mobile-web-app-title" content="ИИмба"',
        'name="apple-mobile-web-app-status-bar-style" content="default"',
    ];

    foreach ($tags as $tag) {
        expect(mb_substr_count(haystack: $layouts, needle: $tag))->toBe(2);
    }
});

test('экран «Нет соединения» открыт и гостю, и вошедшему', function (): void {
    // Страницу кэширует service worker при установке — то есть на первом же
    // посещении, когда человек ещё не вошёл. Закрытая от гостя, она попала бы
    // в кэш переадресацией на вход.
    $this->get(route('offline'))->assertOk()->assertSee('Нет соединения');

    $this->actingAs(User::factory()->create())
        ->get(route('offline'))
        ->assertOk()
        ->assertSee('Нет соединения');
});

test('экран «Нет соединения» обходится без Livewire и ссылок на приложение', function (): void {
    // Офлайн Livewire не получит ни своих обновлений, ни перехода
    // `wire:navigate`: страница обязана работать одной разметкой.
    $page = $this->get(route('offline'))->getContent();

    expect($page)->not->toContain('wire:navigate')
        ->and($page)->not->toContain('wire:id');
});

test('service worker перехватывает только навигацию и кэширует одну страницу', function (): void {
    // Перехваченный запрос Livewire без сети завис бы вместо перехода на экран
    // «Нет соединения», а закэшированный HTML показывал бы вчерашние страницы
    // при работающей сети.
    $worker = (string) file_get_contents(public_path('sw.js'));

    expect($worker)->toContain("addEventListener('fetch'")
        ->and($worker)->toContain("event.request.mode !== 'navigate'")
        ->and($worker)->toContain("const OFFLINE_URL = '/offline';")
        ->and(mb_substr_count(haystack: $worker, needle: 'cache.add'))->toBe(1)
        ->and($worker)->not->toContain('cache.put');
});

test('сборка приложения регистрирует service worker', function (): void {
    // Незарегистрированный worker не даёт ни офлайн-экрана, ни приглашения
    // установить приложение: браузер предлагает установку только сайту
    // с обработчиком `fetch`.
    $entrypoint = (string) file_get_contents(resource_path('js/app.js'));
    $module = (string) file_get_contents(resource_path('js/pwa.js'));

    expect($entrypoint)->toContain("from './pwa';")
        ->and($entrypoint)->toContain('registerServiceWorker();')
        ->and($module)->toContain('navigator.serviceWorker.register(serviceWorkerUrl(), ')
        ->and($module)->toContain("'serviceWorker' in navigator");
});

test('адрес регистрации service worker несёт отпечаток сборки', function (): void {
    // Сам файл `sw.js` от выката к выкату не меняется, а без смены адреса браузер
    // его не перечитывает: worker остаётся прежним, и закэшированный экран
    // «Нет соединения» навсегда остаётся со ссылками на файлы прошлой сборки —
    // однажды они пропадают из HTTP-кэша, и экран открывается без оформления.
    $module = (string) file_get_contents(resource_path('js/pwa.js'));

    expect($module)->toContain('meta[name="build-version"]')
        ->and($module)->toContain('/sw.js?v=');
});

test('страницы объявляют отпечаток сборки, которым меняется адрес service worker', function (): void {
    // Отпечаток берётся из разметки, а не из самой сборки: скрипт регистрации
    // лежит в бандле и меняется только вместе со своим содержимым, тогда как
    // офлайн-экран ссылается ещё и на стили.
    //
    // Сам тег обязан быть на всех четырёх страницах всегда — это и есть защищаемая
    // регрессия: сборку `app.js`, которая регистрирует worker, несут все они,
    // включая страницу входа из Telegram. Значение ему даёт `Vite::manifestHash()`,
    // а при поднятом сервере разработки сборки нет вовсе и отпечаток пуст, поэтому
    // совпадение значения проверяется только по собранному фронтенду: иначе тест
    // проверял бы не разметку, а состояние машины вокруг неё.
    $version = Vite::manifestHash();

    $responses = [
        $this->actingAs(User::factory()->create())->get(route('app')),
        $this->get(route('contacts')),
        $this->get(route('offline')),
        $this->get(route('telegram.entry')),
    ];

    foreach ($responses as $response) {
        $response->assertOk()->assertSee('<meta name="build-version" content="', escape: false);

        if ($version !== null) {
            $response->assertSee('<meta name="build-version" content="'.$version.'">', escape: false);
        }
    }
});

test('включённая настройка выводит кнопку установки в шапке кабинета', function (): void {
    // Кнопка сама по себе не видна: разметка приходит скрытой и открывается
    // только там, где браузер предложил установку.
    Config::set('pwa.install_button', true);

    $this->actingAs(User::factory()->create())
        ->get(route('app'))
        ->assertOk()
        ->assertSee('iimbaInstallButton()', escape: false)
        ->assertSee('Установить приложение');
});

test('по умолчанию кнопки установки в шапке кабинета нет', function (): void {
    // Умолчание настройки и есть проверяемое поведение: без него выпуск
    // с этим кодом сразу начал бы предлагать установку всем.
    expect(config('pwa.install_button'))->toBeFalse();

    $this->actingAs(User::factory()->create())
        ->get(route('app'))
        ->assertOk()
        ->assertDontSee('iimbaInstallButton()', escape: false)
        ->assertDontSee('Установить приложение');
});

test('в сеансе встроенного приложения Telegram кнопки установки нет', function (): void {
    // Приложением человеку служит сам Telegram: устанавливать сайт из его окна
    // некуда, и браузерного приглашения там не бывает. Настройка включена
    // намеренно: иначе кнопку убирало бы умолчание, а не раскладка.
    Config::set('pwa.install_button', true);

    $this->actingAs(User::factory()->create())
        ->withSession([MiniAppSession::FLAG_KEY => true])
        ->get(route('app'))
        ->assertOk()
        ->assertDontSee('iimbaInstallButton()', escape: false);
});

test('фабрика кнопки установки зарегистрирована сборкой', function (): void {
    // Незарегистрированная фабрика оставляет `x-data` неразвёрнутым: Alpine
    // сообщает об этом только в консоли браузера, а кнопка молча не появляется.
    $entrypoint = (string) file_get_contents(resource_path('js/app.js'));

    expect($entrypoint)->toContain('window.iimbaInstallButton = installButton;');
});

test('веб-сервер отдаёт манифест своим типом, а service worker без кэша', function (): void {
    // Расширения `.webmanifest` в таблице типов нет: с типом по умолчанию
    // браузер манифест не читает. А `sw.js` без `no-cache` обновляется
    // не раньше суточного кэша — новая версия worker дошла бы до открытых
    // устройств через сутки.
    expect(webServerLocationBlock('location = /manifest.webmanifest'))->toContain('application/manifest+json')
        ->and(webServerLocationBlock('location = /sw.js'))->toContain('Cache-Control "no-cache"');
});
