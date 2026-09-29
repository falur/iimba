<?php

declare(strict_types=1);

use App\Models\User;
use Symfony\Component\Finder\Finder;

/**
 * Открывающие теги ссылок шаблона: обычная ссылка и кнопка-ссылка TallStackUI.
 * Тег читается до своего закрывающего знака, а `=>` в перечне классов и `->`
 * в вызове метода за конец тега не принимаются.
 *
 * @return array<int, string>
 */
function linkTagsOf(string $template): array
{
    $tags = [];
    $offset = 0;

    while (preg_match('/<(?:a|x-button)[\s>]/u', $template, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
        $start = (int) $match[0][1];
        $cursor = $start;

        do {
            $cursor = strpos($template, '>', $cursor + 1);
        } while ($cursor !== false && in_array($template[$cursor - 1], ['=', '-'], strict: true));

        if ($cursor === false) {
            break;
        }

        $tags[] = substr($template, $start, $cursor - $start + 1);
        $offset = $cursor;
    }

    return $tags;
}

/**
 * Ведёт ли ссылка на маршрут приложения, который отвечает переадресацией
 * на чужой домен. Такая ссылка уходит обычным переходом браузера: документ
 * всё равно сменится на страницу стороннего сайта, а перехваченный переход
 * увёл бы ответ в разбор чужой разметки.
 */
function leadsOffsite(string $tag): bool
{
    $offsiteRedirectRoutes = ['auth.social.redirect'];

    foreach ($offsiteRedirectRoutes as $routeName) {
        if (str_contains($tag, sprintf("route('%s'", $routeName))) {
            return true;
        }
    }

    return false;
}

function crossesPublicBundleBoundary(string $tag, string $template): bool
{
    if (in_array($template, [
        'components/landing-photo-collage.blade.php',
        'components/landing-media-tools.blade.php',
        'components/landing-workspace.blade.php',
    ], true)) {
        return true;
    }

    return ($template === 'components/layouts/guest.blade.php' && str_contains($tag, "route(auth()->check() ? 'app' : 'login')"))
        || ($template === 'livewire/home.blade.php' && str_contains($tag, "route(auth()->check() ? 'app' : 'login')"))
        || ($template === 'livewire/direction-page.blade.php' && str_contains($tag, 'route($direction->ctaRoute)'))
        || ($template === 'livewire/auth/login.blade.php'
            && (str_contains($tag, "route('legal.terms')") || str_contains($tag, "route('legal.personal-data')")));
}

/**
 * Теги готовой разметки, ведущие на этот адрес. Их бывает несколько:
 * один и тот же раздел открывают и вкладка навигации, и кнопка кабинета.
 *
 * @return array<int, string>
 */
function renderedLinkTagsTo(string $html, string $href): array
{
    $tags = [];
    $offset = 0;

    while (($at = strpos($html, 'href="'.$href.'"', $offset)) !== false) {
        $start = (int) strrpos(substr($html, 0, $at), '<');
        $end = (int) strpos($html, '>', $at);

        $tag = substr($html, $start, $end - $start + 1);

        if (preg_match(pattern: '/^<a[\s>]/', subject: $tag) === 1) {
            $tags[] = $tag;
        }
        $offset = $end;
    }

    return $tags;
}

test('внутренние ссылки одного набора скриптов несут wire:navigate', function (): void {
    $forgotten = [];

    $templates = Finder::create()
        ->files()
        ->in(resource_path('views'))
        ->name('*.blade.php');

    foreach ($templates as $template) {
        foreach (linkTagsOf($template->getContents()) as $tag) {
            if (! str_contains($tag, 'route(')) {
                continue;
            }

            // Новая вкладка уходит обычным переходом браузера.
            if (str_contains($tag, 'target="_blank"')) {
                continue;
            }

            if (leadsOffsite($tag)) {
                continue;
            }

            if (crossesPublicBundleBoundary($tag, $template->getRelativePathname())) {
                continue;
            }

            // Редактор изображений держит на странице приложение Vue во весь
            // экран и живёт под собственным макетом: переход без перезагрузки
            // оставил бы холст в памяти со слушателями окна.
            if (str_contains($tag, "route('image-editor'")) {
                continue;
            }

            if (! str_contains($tag, 'wire:navigate')) {
                $forgotten[] = $template->getRelativePathname().': '.$tag;
            }
        }
    }

    expect($forgotten)->toBe([]);
});

test('публичные ссылки сохраняют переходы внутри сайта и перезагружают вход', function (): void {
    $html = (string) $this->get(route('home'))->assertOk()->getContent();

    $addresses = [
        route('home'),
        route('contacts'),
        route('legal.terms'),
        route('legal.personal-data'),
    ];

    foreach ($addresses as $href) {
        $tags = renderedLinkTagsTo($html, $href);

        expect($tags)->not->toBe([]);

        foreach ($tags as $tag) {
            expect($tag)->toContain('wire:navigate');
        }
    }

    foreach (renderedLinkTagsTo($html, route('login')) as $tag) {
        expect($tag)->not->toContain('wire:navigate');
    }

    foreach (['app', 'chats.index', 'images.index', 'videos.index', 'audio.index'] as $routeName) {
        foreach (renderedLinkTagsTo($html, route($routeName)) as $tag) {
            expect($tag)->not->toContain('wire:navigate');
        }
    }
});

test('ссылки кабинета доходят до разметки с переходом без перезагрузки', function (): void {
    $this->actingAs(User::factory()->create());

    $html = (string) $this->get(route('app'))->assertOk()->getContent();

    // Главной в перечне нет намеренно: логотип шапки кабинета ведёт в сам
    // кабинет, а не на публичную страницу, и другой ссылки на главную
    // в кабинете не появляется.
    $addresses = [
        route('chats.index'),
        route('images.index'),
        route('videos.index'),
        route('audio.index'),
        route('transactions'),
        route('profile.edit'),
        route('legal.personal-data'),
        route('legal.terms'),
    ];

    foreach ($addresses as $href) {
        $tags = renderedLinkTagsTo($html, $href);

        expect($tags)->not->toBe([]);

        foreach ($tags as $tag) {
            expect($tag)->toContain('wire:navigate');
        }
    }

    // Раздел открывают и вкладка навигации, и кнопка кабинета, собранная
    // компонентом TallStackUI: атрибут обязан доходить до разметки и через неё.
    expect(count(renderedLinkTagsTo($html, route('chats.index'))))->toBeGreaterThan(1);
    expect($html)->not->toContain('<footer');
});

test('постоянная навигация ведёт во все четыре раздела генерации', function (string $route): void {
    $this->actingAs(User::factory()->create());

    $html = (string) $this->get(route('app'))->assertOk()->getContent();

    // Вкладка навигации показана на любой странице кабинета, поэтому
    // вернуться в раздел одним нажатием можно из соседнего.
    $navigation = substr($html, (int) strpos($html, 'aria-label="Генерация"'));
    $navigation = substr($navigation, 0, (int) strpos($navigation, '</nav>'));

    expect(renderedLinkTagsTo($navigation, route($route)))->not->toBe([]);
})->with(['chats.index', 'images.index', 'videos.index', 'audio.index']);
